<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Helper;

use Magento\Framework\App\Helper\AbstractHelper;
use Magento\Framework\App\Helper\Context;
use Magento\Framework\HTTP\Client\CurlFactory;

/**
 * HTTP client for the Mobipaid API.
 *
 * Only https requests to live.mobipaid.io and test.mobipaid.io are sent, over TLS 1.2+,
 * without redirects and with a 30 second timeout; only GET requests are retried.
 *
 * @since 1.0.0
 */
class Curl extends AbstractHelper
{
    /**
     * Hosts the client may call.
     */
    public const ALLOWED_HOSTS = ['live.mobipaid.io', 'test.mobipaid.io'];

    /**
     * Total request timeout in seconds.
     */
    public const TIMEOUT = 30;

    /**
     * Connection timeout in seconds.
     */
    public const CONNECT_TIMEOUT = 10;

    /**
     * Attempts for a GET request; POST and PUT are never retried.
     */
    public const MAX_GET_ATTEMPTS = 3;

    /**
     * HTTP methods the client may send.
     */
    public const METHODS = ['GET', 'POST', 'PUT'];

    /**
     * HTTP status codes whose JSON body is returned to the caller.
     */
    private const READABLE_STATUSES = [200, 201, 202, 400, 401, 403, 404, 422];

    /**
     * Factory for Magento's cURL client.
     *
     * @var CurlFactory
     */
    private CurlFactory $curlFactory;

    /**
     * Writes redacted messages to the Mobipaid log.
     *
     * @var Logger
     */
    private Logger $logger;

    /**
     * Create the client.
     *
     * A new cURL client is created for every request, so headers
     * and options never leak from one request to the next.
     *
     * @param Context $context Helper context.
     * @param CurlFactory $curlFactory Factory for Magento's cURL client.
     * @param Logger $logger Mobipaid logger.
     * @return void
     */
    public function __construct(Context $context, CurlFactory $curlFactory, Logger $logger)
    {
        parent::__construct($context);
        $this->curlFactory = $curlFactory;
        $this->logger = $logger;
    }

    /**
     * Send a request to the Mobipaid API.
     *
     * The URL, method and access key are validated first; GET is retried on
     * network errors and 5xx responses, POST and PUT are sent once.
     *
     * @param string $url Absolute API URL.
     * @param array $request Request body, sent as JSON for POST and PUT.
     * @param string $accessKey Mobipaid access key.
     * @param string $method GET, POST or PUT.
     * @param bool $isJsonDecoded Return the decoded array instead of the raw body.
     * @return array|string|false Response body, or false when the request failed.
     */
    public function sendRequest(
        string $url,
        array $request,
        string $accessKey,
        string $method = 'GET',
        bool $isJsonDecoded = true
    ): array|string|false {
        $response = $this->exchange($url, $request, $accessKey, $method);

        return null === $response
            ? false
            : $this->readResponse($response['status'], $response['body'], $isJsonDecoded);
    }

    /**
     * Send a request and return the HTTP status with the decoded body.
     *
     * For callers that must tell API errors apart; status 0 means the
     * request was blocked or never got a response.
     *
     * @param string $url Absolute API URL.
     * @param array $request Request body, sent as JSON for POST and PUT.
     * @param string $accessKey Mobipaid access key.
     * @param string $method GET, POST or PUT.
     * @return array{status: int, body: array} Status and decoded JSON body.
     */
    public function request(string $url, array $request, string $accessKey, string $method = 'GET'): array
    {
        $response = $this->exchange($url, $request, $accessKey, $method);
        if (null === $response) {
            return ['status' => 0, 'body' => []];
        }

        $this->logger->info('Mobipaid API response', $response);
        $decoded = json_decode($response['body'], true, 32);

        return ['status' => $response['status'], 'body' => is_array($decoded) ? $decoded : []];
    }

    /**
     * Validate a request, send it and retry GET when it is safe to do so.
     *
     * Returns the last response, which may still be a 5xx after the
     * final attempt, or null when it was blocked or never answered.
     *
     * @param string $url Absolute API URL.
     * @param array $request Request body.
     * @param string $accessKey Mobipaid access key.
     * @param string $method GET, POST or PUT.
     * @return array{status: int, body: string}|null Last response, or null.
     */
    private function exchange(string $url, array $request, string $accessKey, string $method): ?array
    {
        $method = strtoupper($method);

        if (!$this->isAllowedUrl($url) || !in_array($method, self::METHODS, true)) {
            $this->logger->error('Mobipaid API request blocked: URL or method not allowed', ['url' => $url]);
            return null;
        }

        if (!Security::isValidAccessKey($accessKey)) {
            $this->logger->error('Mobipaid API request blocked: access key is missing or malformed');
            return null;
        }

        $attempts = 'GET' === $method ? self::MAX_GET_ATTEMPTS : 1;
        $body = (string)json_encode($request, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $response = null;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            $response = $this->send($url, $method, $body, $accessKey);

            if (null !== $response && $response['status'] < 500) {
                break;
            }
        }

        return $response;
    }

    /**
     * Tell whether a URL may be called.
     *
     * The URL must be https, on an allowed host, on the default
     * port and without credentials.
     *
     * @param string $url URL to check.
     * @return bool True when the URL may be called.
     */
    public function isAllowedUrl(string $url): bool
    {
        // Everything up to the path must be the host alone, so a port or credentials never match.
        return 1 === preg_match('~^https://([^/?#]+)~i', $url, $matches)
            && in_array(strtolower($matches[1]), self::ALLOWED_HOSTS, true);
    }

    /**
     * Send one HTTP request.
     *
     * Network errors are logged and turned into null, so the caller
     * can decide whether to retry.
     *
     * @param string $url Absolute API URL.
     * @param string $method GET, POST or PUT.
     * @param string $body JSON body.
     * @param string $accessKey Mobipaid access key.
     * @return array{status: int, body: string}|null Response, or null on a network error.
     */
    private function send(string $url, string $method, string $body, string $accessKey): ?array
    {
        $client = $this->curlFactory->create();
        $client->setTimeout(self::TIMEOUT);
        // Magento's client has no put(): PUT is a POST with a custom request method.
        $client->setOptions(('PUT' === $method ? [CURLOPT_CUSTOMREQUEST => 'PUT'] : []) + [
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2,
        ]);
        $client->setHeaders([
            'Authorization' => 'Bearer ' . $accessKey,
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ]);

        try {
            if ('GET' !== $method) {
                $client->post($url, $body);
            } else {
                $client->get($url);
            }
        } catch (\Exception $e) {
            $this->logger->error('Mobipaid API request failed: ' . $e->getMessage(), ['url' => $url]);
            return null;
        }

        return ['status' => (int)$client->getStatus(), 'body' => (string)$client->getBody()];
    }

    /**
     * Turn an HTTP response into the value returned to the caller.
     *
     * Bodies of success and known client error statuses are returned,
     * so the caller can read the Mobipaid error message.
     *
     * @param int $status HTTP status code.
     * @param string $body Response body.
     * @param bool $isJsonDecoded Return the decoded array instead of the raw body.
     * @return array|string|false Response body, or false when it is unusable.
     */
    private function readResponse(int $status, string $body, bool $isJsonDecoded): array|string|false
    {
        $this->logger->info('Mobipaid API response', ['status' => $status, 'body' => $body]);

        if (!in_array($status, self::READABLE_STATUSES, true)) {
            $this->logger->error('Mobipaid API returned HTTP ' . $status);
            return false;
        }

        if (!$isJsonDecoded) {
            return $body;
        }

        $decoded = json_decode($body, true, 32);

        return is_array($decoded) ? $decoded : false;
    }
}
