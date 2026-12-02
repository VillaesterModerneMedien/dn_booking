<?php
namespace DnbookingNamespace\Component\Dnbooking\Administrator\Rule;

\defined('_JEXEC') or die;

use DnbookingNamespace\Component\Dnbooking\Administrator\Helper\PricingHelper;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormRule;
use Joomla\Registry\Registry;

class PricingtiersRule extends FormRule
{
    public function test(\SimpleXMLElement $element, $value, $group = null, ?Registry $input = null, ?Form $form = null)
    {
        if ($input && $input->get('packagepricingmode', 'daily') !== 'tiered') {
            return true;
        }
        try {
            PricingHelper::tiers($value);
            return true;
        } catch (\InvalidArgumentException $e) {
            return false;
        }
    }
}
