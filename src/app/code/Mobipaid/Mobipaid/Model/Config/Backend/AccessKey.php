<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Model\Config\Backend;

use Magento\Config\Model\Config\Backend\Encrypted;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\ValidatorException;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;
use Mobipaid\Mobipaid\Helper\Security;
use Mobipaid\Mobipaid\Model\PosLinkValidator;

/**
 * Validates the Mobipaid access key with Mobipaid, then encrypts it.
 *
 * The section is saved in one transaction, so a key Mobipaid refuses stops
 * the whole save; the masked value (******) checks the saved key again.
 *
 * @since 1.1.0
 */
class AccessKey extends Encrypted
{
    /**
     * Checks the key with Mobipaid and fixes the POS link currencies.
     *
     * @var PosLinkValidator
     */
    private PosLinkValidator $posLinkValidator;

    /**
     * Create the backend model.
     *
     * Takes Magento's Encrypted dependencies plus the POS link validator,
     * all injected by the object manager.
     *
     * @param Context $context Model context.
     * @param Registry $registry Registry.
     * @param ScopeConfigInterface $config Scope config.
     * @param TypeListInterface $cacheTypeList Cache type list.
     * @param EncryptorInterface $encryptor Encryptor.
     * @param PosLinkValidator $posLinkValidator Mobipaid POS link validator.
     * @param AbstractResource|null $resource Resource model.
     * @param AbstractDb|null $resourceCollection Resource collection.
     * @param array $data Model data.
     * @return void
     */
    public function __construct(
        Context $context,
        Registry $registry,
        ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        EncryptorInterface $encryptor,
        PosLinkValidator $posLinkValidator,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        $this->posLinkValidator = $posLinkValidator;
        parent::__construct(
            $context,
            $registry,
            $config,
            $cacheTypeList,
            $encryptor,
            $resource,
            $resourceCollection,
            $data
        );
    }

    /**
     * Check the access key format and check it with Mobipaid, then encrypt it.
     *
     * Whitespace pasted around the key is removed first; an empty key
     * is saved without calling Mobipaid.
     *
     * @return $this
     * @throws ValidatorException When the key is malformed or Mobipaid refuses it.
     */
    public function beforeSave()
    {
        $value = trim((string)$this->getValue());
        $this->setValue($value);
        $isMasked = 1 === preg_match('/^\*+$/D', $value);

        if ('' !== $value && !$isMasked && !Security::isValidAccessKey($value)) {
            throw new ValidatorException(
                __('The Mobipaid access key is not valid. Copy it again from the Mobipaid developer portal.')
            );
        }

        $accessKey = $isMasked ? (string)$this->_encryptor->decrypt($this->getOldValue()) : $value;
        if ('' !== $accessKey) {
            $this->posLinkValidator->validate(
                $accessKey,
                (string)($this->getScope() ?: 'default'),
                (int)$this->getScopeId()
            );
        }

        return parent::beforeSave();
    }
}
