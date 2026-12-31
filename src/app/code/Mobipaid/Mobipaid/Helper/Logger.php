<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Helper;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Psr\Log\LoggerInterface;

/**
 * Mobipaid log writer with redaction and an on/off switch.
 *
 * Info messages are written only when "Enable Logging" is on; warnings and errors
 * are always written. Every message and context is redacted first.
 *
 * @since 1.0.0
 */
class Logger
{
    /**
     * Config path of the "Enable Logging" setting.
     */
    public const XML_PATH_ENABLED = 'general/mobipaid_settings/mobipaid_log';

    /**
     * Monolog channel that writes var/log/mobipaid_log.log.
     *
     * @var LoggerInterface
     */
    private LoggerInterface $logger;

    /**
     * Store configuration reader.
     *
     * @var ScopeConfigInterface
     */
    private ScopeConfigInterface $scopeConfig;

    /**
     * Create the logger.
     *
     * The Monolog channel is configured in etc/di.xml, so this class
     * works with Monolog 2 (Magento 2.4.6) and Monolog 3 (2.4.7+).
     *
     * @param LoggerInterface $logger Mobipaid Monolog channel.
     * @param ScopeConfigInterface $scopeConfig Store configuration reader.
     * @return void
     */
    public function __construct(LoggerInterface $logger, ScopeConfigInterface $scopeConfig)
    {
        $this->logger = $logger;
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * Write an informational message when logging is enabled.
     *
     * Used for the normal payment flow; skipped entirely when the
     * merchant has not turned on "Enable Logging".
     *
     * @param string $message Message text.
     * @param array $context Extra data, redacted before writing.
     * @return void
     */
    public function info(string $message, array $context = []): void
    {
        if ($this->isEnabled()) {
            $this->logger->info($this->clean($message), $this->cleanContext($context));
        }
    }

    /**
     * Write a warning, whether or not logging is enabled.
     *
     * Used for rejected webhooks and other security events, which
     * the merchant must be able to see after the fact.
     *
     * @param string $message Message text.
     * @param array $context Extra data, redacted before writing.
     * @return void
     */
    public function warning(string $message, array $context = []): void
    {
        $this->logger->warning($this->clean($message), $this->cleanContext($context));
    }

    /**
     * Write an error, whether or not logging is enabled.
     *
     * Used for failed API calls and failed order updates that need
     * the merchant's attention.
     *
     * @param string $message Message text.
     * @param array $context Extra data, redacted before writing.
     * @return void
     */
    public function error(string $message, array $context = []): void
    {
        $this->logger->error($this->clean($message), $this->cleanContext($context));
    }

    /**
     * Tell whether "Enable Logging" is on.
     *
     * Read from the store scope of the current request,
     * so each store view can switch it separately.
     *
     * @return bool True when info messages are written.
     */
    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_ENABLED, ScopeInterface::SCOPE_STORE);
    }

    /**
     * Redact a message.
     *
     * Card numbers, access keys, tokens and bearer
     * headers in the text are masked.
     *
     * @param string $message Message text.
     * @return string Redacted message.
     */
    private function clean(string $message): string
    {
        return (string)Security::redact($message);
    }

    /**
     * Redact a context array.
     *
     * Sensitive keys such as access_key, email or
     * token are replaced at any depth.
     *
     * @param array $context Extra data.
     * @return array Redacted data.
     */
    private function cleanContext(array $context): array
    {
        return (array)Security::redact($context);
    }
}
