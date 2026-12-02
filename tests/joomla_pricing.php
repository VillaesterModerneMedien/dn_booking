<?php
/** Integration test; runs only against the local Joomla installation, rolls DB changes back. */
const _JEXEC = 1;
$_SERVER['HTTP_HOST'] = 'localhost:8099';
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';
define('JPATH_BASE', getenv('BOOKING_JOOMLA_ROOT') ?: '/srv/www/joomla/booking');
require JPATH_BASE . '/includes/defines.php';
require JPATH_BASE . '/includes/framework.php';
use Joomla\CMS\Factory;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Layout\FileLayout;
use Joomla\Database\DatabaseInterface;
use DnbookingNamespace\Component\Dnbooking\Administrator\Helper\DnbookingHelper as H;
use DnbookingNamespace\Component\Dnbooking\Administrator\Helper\PricingHelper as P;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')->alias(Joomla\Session\SessionInterface::class, 'session.cli');
$app = $container->get(Joomla\CMS\Application\SiteApplication::class);
Factory::$application = $app;
$app->createExtensionNamespaceMap();
$app->loadIdentity(new Joomla\CMS\User\User());
$app->loadLanguage(new Joomla\CMS\Language\Language('de-DE'));
Factory::$language = $app->getLanguage();
$app->loadDocument(new Joomla\CMS\Document\HtmlDocument());
$app->getLanguage()->load('com_dnbooking', JPATH_ADMINISTRATOR, 'de-DE', true);
if (Joomla\CMS\Language\Text::_('COM_DNBOOKING_TOTAL_LABEL') === 'COM_DNBOOKING_TOTAL_LABEL') {
    throw new RuntimeException('Component translations did not load');
}
$factory = $app->bootComponent('com_dnbooking')->getMVCFactory();
$params = ComponentHelper::getParams('com_dnbooking');
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
$params->set('packagepricingmode', 'tiered');
$params->set('packagepricetiers', [['persons'=>1,'price'=>25],['persons'=>10,'price'=>22],['persons'=>20,'price'=>19]]);
$params->set('packagepriceregular', 25); $params->set('packagepricecustom', 30);
$params->set('admissionpriceregular', 8); $params->set('admissionpricecustom', 10);
$form = Form::getInstance('pricing-test', JPATH_ADMINISTRATOR . '/components/com_dnbooking/config.xml', [], true, '/config');
$field = $form->getField('packagepricetiers');
check($field instanceof Joomla\CMS\Form\Field\SubformField, 'Subform found');
check(str_contains($field->input, 'packagepricetiers'), 'Subform renders');
$valid = ['packagepricingmode'=>'tiered','packagepricetiers'=>[['persons'=>1,'price'=>'25,50'],['persons'=>10,'price'=>'22']]];
// Validate the real config field, isolated from other mandatory component settings.
$validation = new Form('tier-validation');
$validation->load('<form>' . $form->getXml()->xpath('//field[@name="packagepricetiers"]')[0]->asXML() . '<field name="packagepricingmode" type="hidden" /></form>');
check($validation->validate($valid), 'Valid tiers: ' . json_encode($validation->getErrors()));
$valid['packagepricetiers'][1]['persons']=1;
check(!$validation->validate($valid), 'Duplicate tiers rejected');
$valid['packagepricetiers'] = [];
check(!$validation->validate($valid), 'Empty tiered config rejected');
$valid['packagepricingmode'] = 'daily';
check($validation->validate($valid), 'Empty tiers allowed in daily mode');
$valid['packagepricetiers'] = [['persons'=>10,'price'=>'invalid']];
check($validation->validate($valid), 'Inactive tiers do not block daily mode');
echo "Real Joomla config/subform validation passed\n";
$db = $container->get(DatabaseInterface::class);
$db->transactionStart();
try {
    $db->setQuery('SELECT id FROM #__dnbooking_reservations ORDER BY id DESC LIMIT 1');
    $existingId = (int) $db->loadResult();
    check($existingId > 0, 'Fixture reservation exists');
    $table = $factory->createTable('Reservation', 'Administrator');
    $table->load($existingId);
    $table->id = 0;
    $table->reservation_token = 'pricing-test-' . bin2hex(random_bytes(6));
    $table->reservation_date = '2026-12-10 12:00:00';
    $table->additional_info = ['visitorsPackage'=>15, 'visitors'=>2, '_pricing'=>['version'=>1,'total'=>0]];
    $db->setQuery('SELECT id, price FROM #__dnbooking_extras ORDER BY id DESC LIMIT 2');
    $extraRows = $db->loadAssocList();
    $table->extras_ids = [];
    $expectedExtras = 0.0;
    foreach ($extraRows as $index => $extraRow) {
        $amount = $index + 2;
        $table->extras_ids[] = ['extra_id'=>(int) $extraRow['id'], 'extra_count'=>$amount];
        $expectedExtras += round((float) $extraRow['price'], 2) * $amount;
    }
    $table->additional_infos2 = ['addinfos2_subform'=>[]];
    check($table->store(), 'Store booking: ' . $table->getError());
    $testId = (int) $table->id;
    $model = $factory->createModel('Reservation', 'Administrator', ['ignore_request'=>true]);
    $item = Joomla\Utilities\ArrayHelper::fromObject($model->getItem($testId));
    $pricing = H::reservationPricing($item);
    check((float) $pricing['package_total'] === 330.0, 'Stored tier calculation');
    check((float) $pricing['extras_total'] === round($expectedExtras, 2), 'Extras matched by ID and quantity');
    check((float) $item['reservation_price'] === (float) $pricing['total'], 'Stored total equals positions');
    $params->set('packagepricetiers', [['persons'=>1,'price'=>999]]);
    $params->set('admissionpriceregular', 999);
    check(H::reservationPricing($item) === $pricing, 'Saved prices survive tariff change');
    $table->load($testId);
    $table->additional_info = P::infos($table->additional_info);
    unset($table->additional_info['_pricing']); // The backend form does not submit server metadata.
    $table->extras_ids = P::infos($table->extras_ids);
    $table->additional_infos2 = P::infos($table->additional_infos2);
    $table->discount = 5;
    check($table->store(), 'Metadata-only save');
    check((float) $table->reservation_price === (float) $pricing['total'], 'Metadata edit retains saved tariff');
    $table->load($testId);
    $table->additional_info = P::infos($table->additional_info);
    $table->additional_info['visitorsPackage'] = 20;
    $table->extras_ids = P::infos($table->extras_ids);
    $table->additional_infos2 = P::infos($table->additional_infos2);
    check($table->store(), 'Guest count save');
    check((float) P::infos($table->additional_info)['_pricing']['package_total'] === 19980.0, 'Changed guests use current tariff');
    $params->set('packagepricetiers', [['persons'=>1,'price'=>25],['persons'=>10,'price'=>22]]);
    $params->set('admissionpriceregular', 8);
    $item['published'] = 4; $item['discount'] = 5;
    $item['customer_notes'] = 'Testbuchung Staffelpreise'; $item['admin_notes'] = ''; 
    $item['customer'] = ['firstname'=>'Test', 'lastname'=>'Buchung', 'salutation'=>'',
        'address'=>'Teststraße 1', 'zip'=>'12345', 'city'=>'Teststadt', 'country'=>'Deutschland',
        'email'=>'test@example.invalid', 'phone'=>'0000'];
    $output = getenv('BOOKING_TEST_OUTPUT') ?: '/tmp/dn-booking-pricing';
    if (!is_dir($output)) mkdir($output, 0777, true);
    $expected = number_format($pricing['package_total'], 2, ',', '.');
    foreach (['reservation.reservation_table','daydashboards.pdfs.daysheet','mail.html_ordertable_price'] as $name) {
        $layout = new FileLayout($name, JPATH_ADMINISTRATOR . '/components/com_dnbooking/layouts');
        $html = $layout->render($item);
        check(str_contains($html, $expected), 'Package total in ' . $name);
        check(str_contains($html, number_format($pricing['total'], 2, ',', '.')), 'Grand total in ' . $name);
        file_put_contents($output . '/' . str_replace('.', '-', $name) . '.html', $html);
        if ($name === 'daydashboards.pdfs.daysheet') {
            $pdf = new Mpdf\Mpdf(['tempDir'=>'/tmp', 'format'=>'A4']);
            $pdf->WriteHTML(file_get_contents(JPATH_ROOT . '/media/com_dnbooking/css/printpdf.css'), Mpdf\HTMLParserMode::HEADER_CSS);
            $pdf->WriteHTML($html);
            $pdf->Output($output . '/cashier.pdf', 'F');
        }
    }
    $preview = $item;
    unset($preview['id']);
    $preview['additional_info'] = P::infos($preview['additional_info']);
    $preview['additional_infos2'] = P::infos($preview['additional_infos2']);
    $preview['room_id'] = (object) $preview['room'];
    $preview['isHolidayOrWeekend'] = $preview['holiday'];
    $html = (new FileLayout('reservation.modal', JPATH_ROOT . '/components/com_dnbooking/layouts'))->render($preview);
    check(str_contains($html, $expected), 'Frontend preview package price');
    $dashboard = new class {
        public $item;
        public function render() {
            ob_start();
            include JPATH_ADMINISTRATOR . '/components/com_dnbooking/tmpl/daydashboards/default_item.php';
            return ob_get_clean();
        }
    };
    $dashboard->item = (object) $item;
    check(str_contains($dashboard->render(), $expected), 'Dashboard package price');
    // A legacy booking must not be retroactively repriced by a status/discount edit.
    $db->setQuery('UPDATE #__dnbooking_reservations SET additional_info = '
        . $db->quote(json_encode(['visitorsPackage'=>15, 'visitors'=>2]))
        . ', reservation_price = ' . $db->quote('123.45') . ' WHERE id = ' . $testId)->execute();
    $table->load($testId);
    $table->additional_info = P::infos($table->additional_info);
    $table->extras_ids = P::infos($table->extras_ids);
    $table->additional_infos2 = P::infos($table->additional_infos2);
    $table->discount = 7;
    check($table->store(), 'Legacy metadata save');
    check((float) $table->reservation_price === 123.45, 'Legacy stored total retained');
    check(!isset(P::infos($table->additional_info)['_pricing']), 'No invented historical rates');
    check((float) H::reservationPricing($table->getProperties())['total'] === 123.45, 'Legacy document total retained');
    echo "Booking persistence, tariff changes, backend, mail and cashier PDF passed\n";
} finally {
    $db->transactionRollback();
}
