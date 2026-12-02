<?php
/**
 * @package     Joomla.Administrator
 * @subpackage  com_dnbooking
 *
 * @copyright   Copyright (C) 2024 Mario Hewera. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace DnbookingNamespace\Component\Dnbooking\Administrator\Table;

\defined('_JEXEC') or die;

use DnbookingNamespace\Component\Dnbooking\Administrator\Extension\ReservationSoldTrait;
use DnbookingNamespace\Component\Dnbooking\Administrator\Helper\DnbookingHelper;
use Joomla\CMS\Component\ComponentHelper;
use DnbookingNamespace\Component\Dnbooking\Administrator\Helper\PricingHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Application\ApplicationHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Table\Table;
use Joomla\CMS\Tag\TaggableTableInterface;
use Joomla\CMS\Tag\TaggableTableTrait;
use Joomla\CMS\Versioning\VersionableTableInterface;
use Joomla\Database\DatabaseDriver;
use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;
use Joomla\Utilities\ArrayHelper;

/**
 * Reservation Table class.
 *
 * @since  1.0.0
 */
class ReservationTable extends Table implements VersionableTableInterface, TaggableTableInterface
{
	use TaggableTableTrait;

	/**
	 * Indicates that columns fully support the NULL value in the database
	 *
	 * @var    boolean
	 * @since  1.0.0
	 */
	protected $_supportNullValue = true;

	/**
	 * Ensure the params and metadata in json encoded in the bind method
	 *
	 * @var    array
	 * @since  1.0.0
	 */
	//protected $_jsonEncode = array('params', 'metadata');

	/**
	 * Constructor
	 *
	 * @param   DatabaseDriver  $db  Database connector object
	 *
	 * @since   1.0.0
	 */
	public function __construct(DatabaseDriver $db)
	{
		$this->typeAlias = 'com_dnbooking.reservation';

		parent::__construct('#__dnbooking_reservations', 'id', $db);
	}

	/**
	 * Overloaded check function
	 *
	 * @return  boolean  True on success, false on failure
	 *
	 * @see     \JTable::check
	 * @since   1.0.0
	 */
	public function check()
	{
		try
		{
			parent::check();
		}
		catch (\Exception $e)
		{
			$this->setError($e->getMessage());

			return false;
		}

		if (!$this->modified)
		{
			$this->modified = $this->created;
		}

		return true;
	}

	/**
	 * Method to store a row
	 *
	 * @param   boolean  $updateNulls  True to update fields even if they are null.
	 *
	 * @return  boolean  True on success, false on failure.
	 */
	public function store($updateNulls = false)
	{
		$date   = Factory::getDate()->toSql();
		$db = $this->getDbo();
		$app = Factory::getApplication();
		$user = $app->getIdentity();
		$holiday = DnbookingHelper::checkHolidays($this->reservation_date);
		$customPrice = DnbookingHelper::checkPrice($this->reservation_date);

		if($holiday || $customPrice){
			$higherPrice = 1;
		}
		else{
			$higherPrice = 0;
		}

		if($user->guest == 1){
			$this->published = 1;
		}

		$this->holiday = $higherPrice;

		// Set created date if not set.
		if (!(int) $this->created)
		{
			$this->created = $date;
		}

		//$this->extras_ids = json_encode($this->extras_ids);

		foreach ($this->extras_ids as $key => $value)
		{
			if (empty($value['extra_count']))
			{
				unset($this->extras_ids[$key]);
			}
		}

		$this->reservation_date = Factory::getDate($this->reservation_date, 'UTC')->toSql();

        // Never trust a snapshot submitted by a browser. Read it from the stored record.
        $this->additional_info = PricingHelper::infos($this->additional_info);
        unset($this->additional_info['_pricing']);
        $previous = null;
        if ($this->id) {
            $previous = new self($db);
            $previous->load($this->id);
        }
        $snapshot = $previous ? PricingHelper::snapshot($previous->getProperties()) : null;
        $unchanged = $previous && PricingHelper::fingerprint($previous->getProperties()) === PricingHelper::fingerprint($this->getProperties());
        if ($unchanged) {
            if ($snapshot) {
                $this->additional_info['_pricing'] = $snapshot;
            }
            // Legacy bookings have no recoverable historic unit prices. Keep their stored total.
            $reservation_price = $snapshot ? $snapshot['total'] : (float) $previous->reservation_price;
        } else {
            try {
                $reservation_price = $this->_calcPrice();
            } catch (\RuntimeException $e) {
                $this->setError($e->getMessage());
                return false;
            }
        }

		$this->reservation_price = $reservation_price;

		$this->extras_ids         = json_encode($this->extras_ids);
		$this->additional_info   = json_encode($this->additional_info);
		$this->additional_infos2 = json_encode($this->additional_infos2);

		if ($this->id)
		{
			$this->modified = $date;
		}
		else
		{

			if (!(int) $this->modified)
			{
				$this->modified = $date;
			}

		}

		// Verify that the alias is unique
		$table = Table::getInstance('ReservationTable', __NAMESPACE__ . '\\', array('dbo' => $db));

		return parent::store($updateNulls);
	}


	/**
	 * Get the type alias for the history table
	 *
	 * @return  string  The alias as described above
	 *
	 * @since   1.0.0
	 */
	public function getTypeAlias()
	{
		return $this->typeAlias;
	}

	protected function _calcPrice()
	{

        $factory = Factory::getApplication()->bootComponent('com_dnbooking')->getMVCFactory();
        $roomModel = $factory->createModel('Room', 'Administrator');
        $room = ArrayHelper::fromObject($roomModel->getItem($this->room_id));
        $extraModel = $factory->createModel('Extra', 'Administrator');
        $extras = [];
        $extrasTotal = 0;
        foreach ($this->extras_ids as $extra) {
            if ((int) $extra['extra_count'] <= 0) {
                continue;
            }
            $record = $extraModel->getItem((int) $extra['extra_id']);
            if (!$record || !$record->id) {
                continue;
            }
            $unit = round((float) $record->price, 2);
            $amount = (int) $extra['extra_count'];
            $lineTotal = round($unit * $amount, 2);
            $extras[] = ['name' => $record->title, 'amount' => $amount,
                'price_single' => $unit, 'price_total' => $lineTotal];
            $extrasTotal += $lineTotal;
        }
        try {
            $pricing = PricingHelper::calculate($this->additional_info, $room, $extrasTotal,
                $this->holiday, ComponentHelper::getParams('com_dnbooking'));
        } catch (\InvalidArgumentException $e) {
            throw new \RuntimeException(Text::_($e->getMessage()), 0, $e);
        }
        $pricing['extras'] = $extras;
        $this->additional_info['_pricing'] = $pricing;
        $totalCosts = $pricing['total'];

		return $totalCosts;
	}

}
