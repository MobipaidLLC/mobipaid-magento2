<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Helper;

// phpcs:disable Magento2.Functions.StaticFunction -- stateless pure functions, nothing to intercept.

/**
 * Validation, webhook token and log redaction helpers.
 *
 * Pure functions with no Magento dependencies, shared by the controllers,
 * the payment method and the logger so every input is checked the same way.
 *
 * @since 1.1.0
 */
class Security
{
    /**
     * Text that replaces a redacted value.
     */
    public const REDACTED = '[REDACTED]';

    /**
     * Normalised key names whose values are always redacted.
     * Keys are lower-cased and stripped of non-alphanumerics before matching.
     */
    private const SENSITIVE_KEYS_EXACT = [
        'pan',
        'pin',
        'accesskey',
        'apikey',
        'expiry',
        'expirydate',
        'expmonth',
        'expyear',
        'trackdata',
        'fax',
        'securepayment',
    ];

    /**
     * Key fragments that mark a key as sensitive wherever they appear in it.
     */
    private const SENSITIVE_KEY_FRAGMENTS = [
        'token',
        'secret',
        'password',
        'authorization',
        'cookie',
        'cardnumber',
        'cvv',
        'cvc',
        'email',
        'phone',
        'address',
        'firstname',
        'lastname',
    ];

    /**
     * Build the webhook token sent to Mobipaid in the response URL.
     *
     * HMAC-SHA256 keyed with the per-order secret, so the token cannot be forged
     * without the secret and is not open to length-extension attacks.
     *
     * @param string $orderId Order increment ID.
     * @param string $currency Order currency (ISO 4217).
     * @param string $reference Mobipaid reference stored on the payment.
     * @param string $secretKey Per-order random secret.
     * @return string 64 character lowercase hex digest.
     */
    public static function webhookToken(string $orderId, string $currency, string $reference, string $secretKey): string
    {
        return hash_hmac('sha256', $orderId . '|' . strtoupper($currency) . '|' . $reference, $secretKey);
    }

    /**
     * Compare a received token with the expected token in constant time.
     *
     * Empty or malformed values never match, so a missing secret
     * cannot be bypassed with an empty token.
     *
     * @param mixed $provided Token received in the request.
     * @param string $expected Expected token.
     * @return bool True when both tokens are well formed and equal.
     */
    public static function verifyWebhookToken(mixed $provided, string $expected): bool
    {
        return self::isWellFormedToken($provided)
            && self::isWellFormedToken($expected)
            && hash_equals($expected, $provided);
    }

    /**
     * Check the shape of a webhook token.
     *
     * Only 64 character lowercase hex (HMAC-SHA256) is accepted;
     * anything else is rejected before any comparison is made.
     *
     * @param mixed $token Value to check.
     * @return bool True when the value is a well formed token.
     */
    public static function isWellFormedToken(mixed $token): bool
    {
        return is_string($token) && 1 === preg_match('/^[a-f0-9]{64}$/D', $token);
    }

    /**
     * Create a random per-order webhook secret.
     *
     * 32 bytes from the CSPRNG, hex encoded, so it can be stored
     * encrypted in the payment additional information.
     *
     * @return string 64 character lowercase hex secret.
     */
    public static function generateSecret(): string
    {
        return bin2hex(random_bytes(32));
    }

    /**
     * Check a Mobipaid payment or transaction ID.
     *
     * IDs are placed in API URL paths, so only letters, digits, dot,
     * underscore and dash are allowed (1 to 128 characters).
     *
     * @param mixed $paymentId Value to check.
     * @return bool True when the value is a safe ID.
     */
    public static function isValidPaymentId(mixed $paymentId): bool
    {
        if (is_int($paymentId)) {
            $paymentId = (string)$paymentId;
        }

        return is_string($paymentId) && 1 === preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$/D', $paymentId);
    }

    /**
     * Check a Magento order increment ID received in a URL.
     *
     * Increment IDs are letters, digits, dash and underscore; prefixes
     * set by custom sequences are allowed (1 to 50 characters).
     *
     * @param mixed $incrementId Value to check.
     * @return bool True when the value is a safe increment ID.
     */
    public static function isValidIncrementId(mixed $incrementId): bool
    {
        return is_string($incrementId) && 1 === preg_match('/^[A-Za-z0-9_-]{1,50}$/D', $incrementId);
    }

    /**
     * Compare two money amounts at the given precision.
     *
     * Both values are rounded to minor units first, so float noise
     * such as 10.1 + 0.2 never causes a false mismatch.
     *
     * @param mixed $amountA First amount.
     * @param mixed $amountB Second amount.
     * @param int $decimals Number of decimals of the currency.
     * @return bool True when both are numeric and equal.
     */
    public static function amountsMatch(mixed $amountA, mixed $amountB, int $decimals = 2): bool
    {
        if (!is_numeric($amountA) || !is_numeric($amountB)) {
            return false;
        }

        $factor = 10 ** max(0, $decimals);

        return (int)round((float)$amountA * $factor) === (int)round((float)$amountB * $factor);
    }

    /**
     * Check the format of a Mobipaid access key.
     *
     * Keys are sent in the Authorization header, so only token-safe
     * characters are allowed (8 to 512 characters).
     *
     * @param mixed $accessKey Value to check.
     * @return bool True when the value looks like an access key.
     */
    public static function isValidAccessKey(mixed $accessKey): bool
    {
        return is_string($accessKey) && 1 === preg_match('/^[A-Za-z0-9._-]{8,512}$/D', $accessKey);
    }

    /**
     * Tell whether an access key belongs to the Mobipaid sandbox.
     *
     * Sandbox keys start with mp_test_; every other key is sent
     * to the live API.
     *
     * @param string $accessKey Access key.
     * @return bool True for a sandbox key.
     */
    public static function isTestKey(string $accessKey): bool
    {
        return str_starts_with($accessKey, 'mp_test_');
    }

    /**
     * Check that a URL is an absolute https URL.
     *
     * Used for the payment page URL returned by the API before the
     * customer is redirected to it.
     *
     * @param mixed $url Value to check.
     * @return bool True for an https URL with a host.
     */
    public static function isHttpsUrl(mixed $url): bool
    {
        if (!is_string($url) || strlen($url) > 2048) {
            return false;
        }

        // Scheme, host and optional port. "@" and "\" are refused, so credentials cannot hide the real host.
        return 1 === preg_match('~^https://[^\s/?#@:\\\\]+(?::\d{1,5})?(?:[/?#]|$)~iD', $url);
    }

    /**
     * Turn a gateway message into short plain text.
     *
     * Tags and control characters are removed and the result is cut
     * to 255 characters, so it is safe to store in order comments.
     *
     * @param mixed $message Message from the gateway.
     * @return string Plain text message, or an empty string.
     */
    public static function plainText(mixed $message): string
    {
        if (!is_scalar($message)) {
            return '';
        }

        $text = strip_tags((string)$message);
        $text = (string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text);

        return mb_substr(trim($text), 0, 255);
    }

    /**
     * Read the error message from a Mobipaid API response as plain text.
     *
     * The API uses "message" or "error_message"; tags and control
     * characters are removed before the text is shown or logged.
     *
     * @param mixed $body Decoded response body, or false for a failed request.
     * @return string Plain text message, empty when there is none.
     */
    public static function apiMessage(mixed $body): string
    {
        foreach (['message', 'error_message'] as $field) {
            $message = is_array($body) ? self::plainText($body[$field] ?? '') : '';
            if ('' !== $message) {
                return $message;
            }
        }

        return '';
    }

    /**
     * Remove secrets, card data and personal data before logging.
     *
     * Arrays and JSON strings are walked recursively; sensitive keys are
     * replaced and free text has card numbers and keys masked.
     *
     * @param mixed $data Value to redact.
     * @return mixed Redacted copy of the value.
     */
    public static function redact(mixed $data): mixed
    {
        if (is_object($data)) {
            $data = get_object_vars($data);
        }

        if (is_array($data)) {
            $clean = [];
            foreach ($data as $key => $value) {
                $clean[$key] = (is_string($key) && self::isSensitiveKey($key)) ? self::REDACTED : self::redact($value);
            }
            return $clean;
        }

        if (!is_string($data)) {
            return $data;
        }

        $trimmed = ltrim($data);
        if ('' !== $trimmed && ('{' === $trimmed[0] || '[' === $trimmed[0])) {
            $decoded = json_decode($data, true);
            if (is_array($decoded)) {
                return self::redact($decoded);
            }
        }

        return self::redactText($data);
    }

    /**
     * Tell whether an array key names a sensitive value.
     *
     * The key is lower-cased and stripped of non-alphanumerics, so
     * access_key, Access-Key and accessKey are all matched.
     *
     * @param string $key Array key.
     * @return bool True when the value must be redacted.
     */
    private static function isSensitiveKey(string $key): bool
    {
        $normalised = strtolower((string)preg_replace('/[^A-Za-z0-9]/', '', $key));

        if (in_array($normalised, self::SENSITIVE_KEYS_EXACT, true)) {
            return true;
        }

        foreach (self::SENSITIVE_KEY_FRAGMENTS as $fragment) {
            if (str_contains($normalised, $fragment)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Redact secrets and card numbers inside free text.
     *
     * Card numbers (13 to 19 digits) keep their last 4 digits; webhook tokens,
     * Mobipaid access keys and bearer tokens are replaced completely.
     *
     * @param string $text Text to redact.
     * @return string Redacted text.
     */
    private static function redactText(string $text): string
    {
        $text = (string)preg_replace_callback(
            '/(?<!\d)(?:\d[ -]?){12,18}\d(?!\d)/',
            static function (array $match): string {
                $digits = (string)preg_replace('/\D/', '', $match[0]);
                return '[PAN ****' . substr($digits, -4) . ']';
            },
            $text
        );

        $patterns = [
            '#(mp_token[=/])[^&/\s"\'<>]+#i' => '$1' . self::REDACTED,
            '#(securePayment[=/])[^&/\s"\'<>]+#i' => '$1' . self::REDACTED,
            '/\bmp_(live|test)_[A-Za-z0-9._-]+/' => 'mp_$1_' . self::REDACTED,
            '#(Bearer\s+)[A-Za-z0-9._~+/=-]+#i' => '$1' . self::REDACTED,
        ];

        return (string)preg_replace(array_keys($patterns), array_values($patterns), $text);
    }
}
