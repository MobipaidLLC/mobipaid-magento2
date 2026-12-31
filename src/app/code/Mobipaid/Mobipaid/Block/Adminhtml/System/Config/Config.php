<?php

/**
 * Copyright © Mobipaid. All rights reserved.
 * See LICENSE.txt for license details.
 */

declare(strict_types=1);

namespace Mobipaid\Mobipaid\Block\Adminhtml\System\Config;

use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

/**
 * Adds the Mobipaid logos to the payment method headings in the admin config.
 *
 * Renders system/config/config.phtml in place of a form field;
 * the template only prepends an image to each method heading.
 *
 * @since 1.0.0
 */
class Config extends Field
{
    /**
     * Template rendered by this block.
     */
    public const JS_TEMPLATE = 'Mobipaid_Mobipaid::system/config/config.phtml';

    /**
     * Use the logo template when no other template is set.
     *
     * Called by Magento when the block is added
     * to the layout.
     *
     * @return $this
     */
    protected function _prepareLayout()
    {
        parent::_prepareLayout();
        if (!$this->getTemplate()) {
            $this->setTemplate(static::JS_TEMPLATE);
        }

        return $this;
    }

    /**
     * Render the block without the scope labels.
     *
     * The logos are not a setting, so the "use default"
     * and scope controls are removed.
     *
     * @param AbstractElement $element Config element.
     * @return string HTML.
     */
    public function render(AbstractElement $element)
    {
        $element->unsScope()->unsCanUseWebsiteValue()->unsCanUseDefaultValue();

        return parent::render($element);
    }

    /**
     * Render the template in place of a form field.
     *
     * The element itself has no input,
     * only the logo script.
     *
     * @param AbstractElement $element Config element.
     * @return string HTML.
     */
    protected function _getElementHtml(AbstractElement $element)
    {
        return $this->_toHtml();
    }
}
