<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Model\Config\Backend;

use Magento\Config\Model\Config\Backend\Encrypted;
use Magento\Framework\Exception\ValidatorException;
use Mobipaid\Mobipaid\Helper\Security;

/**
 * Validates and encrypts the Mobipaid access key on save.
 *
 * A new key must look like a Mobipaid key before it is stored; the masked
 * value shown in the form (******) keeps the saved key unchanged.
 *
 * @since 1.1.0
 */
class AccessKey extends Encrypted
{
 /**
  * Check the new access key, then encrypt it.
  *
  * Whitespace pasted around the key is removed first, so a copied
  * key with a trailing space is still accepted.
  *
  * @return $this
  * @throws ValidatorException When the key does not look like a Mobipaid key.
  */
 public function beforeSave()
 {
  $value = trim((string)$this->getValue());
  $this->setValue($value);

  if ('' !== $value && 1 !== preg_match('/^\*+$/D', $value) && !Security::isValidAccessKey($value)) {
   throw new ValidatorException(
    __('The Mobipaid access key is not valid. Copy it again from the Mobipaid developer portal.')
   );
  }

  return parent::beforeSave();
 }
}
