<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Controller\Payment;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\ResultFactory;
use Mobipaid\Mobipaid\Helper\Security;

/**
 * Receives the payment result webhook from Mobipaid.
 *
 * Rate limited per IP and size limited; the order is trusted only after the
 * HMAC token in the URL matches, then the result is applied by the processor.
 *
 * @since 1.0.0
 */
class HandleStatus extends Index implements HttpPostActionInterface
{
    /**
     * Largest webhook body accepted, in bytes.
     */
    public const MAX_BODY_BYTES = 65536;

    /**
     * Failed attempts allowed per IP within the window.
     */
    public const MAX_FAILURES = 20;

    /**
     * Length of the failure window in seconds.
     */
    public const FAILURE_WINDOW = 900;

    /**
     * Authenticate the webhook and apply the payment result.
     *
     * Answers 200, 400, 403, 413, 422, 429 or 500; Mobipaid retries
     * on 500, and every other answer is final.
     *
     * @return Raw Plain text result with the HTTP status.
     */
    public function execute()
    {
        $clientIp = (string)($this->remoteAddress->getRemoteAddress() ?: 'unknown');
        $bucket = 'webhook:' . $clientIp;

        if ($this->rateLimiter->isLimited($bucket, self::MAX_FAILURES)) {
            $this->logger->warning('Mobipaid webhook rejected: too many failed attempts from ' . $clientIp);
            return $this->respond(429, 'Too Many Requests');
        }

        $request = $this->getRequest();
        $content = $request instanceof HttpRequest ? (string)$request->getContent() : '';
        if (strlen($content) > self::MAX_BODY_BYTES) {
            $this->logger->warning('Mobipaid webhook rejected: body larger than ' . self::MAX_BODY_BYTES . ' bytes');
            return $this->respond(413, 'Payload Too Large');
        }

        $orderId = $this->getRequest()->getParam('orderId');
        $order = $this->loadOrderByIncrementId($orderId);
        $verified = (null !== $order && $this->isMobipaidOrder($order))
            ? $this->webhookToken->verify($order, $this->getRequest()->getParam('mp_token'))
            : false;

        if (null === $verified) {
            $this->logger->warning('Mobipaid webhook rejected for order #' . $orderId . ': order has no 1.1.0 token');
            return $this->respond(403, 'Forbidden');
        }

        if (false === $verified) {
            $this->rateLimiter->recordFailure($bucket, self::FAILURE_WINDOW);
            $this->logger->warning('Mobipaid webhook rejected from ' . $clientIp . ': unknown order or invalid token');
            return $this->respond(403, 'Forbidden');
        }

        $payload = $this->parsePayload($content);
        if (null === $payload) {
            $this->logger->warning('Mobipaid webhook rejected for order #' . $orderId . ': payload is not valid JSON');
            return $this->respond(400, 'Bad Request');
        }

        $this->logger->info('Mobipaid webhook received for order #' . $orderId, ['payload' => $payload]);
        $status = $this->paymentProcessor->apply($order, $this->normalisePayload($payload));

        return $this->respond($status, 200 === $status ? 'OK' : 'Not Processed');
    }

    /**
     * Read the payment result from the request.
     *
     * Mobipaid posts {"response": "<JSON string>"} as JSON or form data;
     * a body that is the result object itself is accepted too.
     *
     * @param string $content Raw request body.
     * @return array|null Decoded payload, or null when it is not a JSON object.
     */
    private function parsePayload(string $content): ?array
    {
        $response = $this->getRequest()->getParam('response');

        if (null === $response && '' !== $content) {
            $body = json_decode($content, true, 32);
            $response = is_array($body) && array_key_exists('response', $body) ? $body['response'] : $body;
        }

        if (is_string($response)) {
            $response = json_decode($response, true, 32);
        }

        return is_array($response) ? $response : null;
    }

    /**
     * Pick the payment fields out of the webhook payload.
     *
     * Reads top-level fields first and the nested response object second;
     * non-scalar values are dropped, and status and currency are upper-cased.
     *
     * @param array $payload Decoded payload.
     * @return array Normalised result for the payment processor.
     */
    private function normalisePayload(array $payload): array
    {
        $nested = is_array($payload['response'] ?? null) ? $payload['response'] : [];
        $custom = is_array($payload['customParameters'] ?? null) ? $payload['customParameters'] : [];

        return [
            'status' => strtoupper($this->scalar($payload['status'] ?? $payload['result'] ?? '')),
            'payment_id' => $this->scalar($payload['payment_id'] ?? $nested['id'] ?? ''),
            'transaction_id' => $this->scalar($payload['transaction_id'] ?? $custom['transaction_id'] ?? ''),
            'currency' => strtoupper($this->scalar($payload['currency'] ?? $nested['currency'] ?? '')),
            'amount' => $this->scalar($payload['amount'] ?? $nested['amount'] ?? ''),
            'result_code' => $this->scalar($payload['result_code'] ?? ''),
            'message' => Security::plainText($payload['message'] ?? $payload['result_description'] ?? ''),
        ];
    }

    /**
     * Turn a payload value into a trimmed string.
     *
     * Arrays and objects become an empty string, so they
     * can never reach the order as data.
     *
     * @param mixed $value Payload value.
     * @return string Trimmed string.
     */
    private function scalar(mixed $value): string
    {
        return is_scalar($value) ? trim((string)$value) : '';
    }

    /**
     * Build the plain text answer for Mobipaid.
     *
     * The body is a fixed word, so no order data
     * is ever echoed back.
     *
     * @param int $status HTTP status code.
     * @param string $text Response body.
     * @return Raw Raw result.
     */
    private function respond(int $status, string $text): Raw
    {
        /** @var Raw $result */
        $result = $this->resultFactory->create(ResultFactory::TYPE_RAW);
        $result->setHttpResponseCode($status);
        $result->setHeader('Content-Type', 'text/plain', true);
        $result->setContents($text);

        return $result;
    }
}
