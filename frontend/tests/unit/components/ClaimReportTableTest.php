<?php

namespace frontend\tests\unit\components;

use frontend\components\ClaimReportTable;
use frontend\controllers\IpaController;
use frontend\controllers\IpcController;
use frontend\controllers\OpaController;
use frontend\controllers\OpcController;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\TestCase;
use Yii;
use yii\data\ArrayDataProvider;
use yii\web\Application;
use yii\web\AssetBundle;
use yii\web\BadRequestHttpException;
use yii\web\Controller;
use yii\web\Session;

class ClaimReportErrorHandler extends \yii\web\ErrorHandler
{
    public function register()
    {
    }
}

trait ClaimReportControllerHarness
{
    protected function facilityCodesSql(bool $forWrite = false): string
    {
        return "'00001'";
    }

    protected function hospitalFacilityCodesSql(): string
    {
        return "'00001'";
    }

    public function render($view, $params = [])
    {
        return $params;
    }
}

class TestOpcController extends OpcController { use ClaimReportControllerHarness; }
class TestOpaController extends OpaController { use ClaimReportControllerHarness; }
class TestIpcController extends IpcController { use ClaimReportControllerHarness; }
class TestIpaController extends IpaController { use ClaimReportControllerHarness; }

class ClaimReportTableTest extends TestCase
{
    private $oldApp;
    private $oldAliases;
    private $app;

    protected function setUp(): void
    {
        $this->oldApp = Yii::$app;
        foreach (['@app', '@runtime', '@webroot', '@web'] as $alias) {
            $this->oldAliases[$alias] = Yii::getAlias($alias, false);
        }
        $this->app = new Application([
            'id' => 'claim-report-test',
            'basePath' => dirname(__DIR__, 3),
            'vendorPath' => dirname(__DIR__, 4) . '/vendor',
            'components' => [
                'db' => ['class' => \yii\db\Connection::class, 'dsn' => 'sqlite::memory:'],
                'errorHandler' => ['class' => ClaimReportErrorHandler::class],
                'request' => [
                    'class' => \yii\web\Request::class,
                    'scriptUrl' => '/index.php',
                    'hostInfo' => 'http://localhost',
                    'url' => '/index.php?r=opc/index',
                ],
            ],
        ]);
        Yii::setAlias('@web', '');
        Yii::setAlias('@webroot', dirname(__DIR__, 3) . '/web');
        $session = $this->createStub(Session::class);
        $session->method('offsetGet')->willReturn('00001');
        $this->app->set('session', $session);
        $this->app->assetManager->bundles = [
            'yii\web\YiiAsset' => new AssetBundle(),
            'yii\web\JqueryAsset' => new AssetBundle(),
            'yii\widgets\ActiveFormAsset' => new AssetBundle(),
            'karatae99\datepicker\DateRangePickerAsset' => new AssetBundle(),
            'karatae99\datepicker\DatePickerLanguageAsset' => new AssetBundle(),
        ];
    }

    protected function tearDown(): void
    {
        Yii::$app = $this->oldApp;
        foreach ($this->oldAliases as $alias => $value) {
            Yii::setAlias($alias, $value === false ? null : $value);
        }
    }

    private function provider(array $params): array
    {
        $this->app->request->setQueryParams($params);
        $rows = [];
        for ($i = 1; $i <= 30; $i++) {
            $rows[] = [
                'cid' => sprintf('%05d', $i),
                'name' => $i === 1 ? '<script>alert(1)</script>' : 'Name ' . $i,
                'cost' => '-12.50',
            ];
        }
        $provider = new ArrayDataProvider(['allModels' => $rows]);
        $provider->id = null;
        return [$provider, ClaimReportTable::configure($provider, $params)];
    }

    public function testAllFourPagesUseSharedTableAndThaiDatePicker(): void
    {
        foreach (['opc' => 'ข้อมูล OP ติด C', 'opa' => 'ข้อมูล OP (A)', 'ipc' => 'ข้อมูล IP ติด C', 'ipa' => 'ข้อมูล IP (A)'] as $id => $title) {
            $params = ['date1' => '2569/10/01', 'date2' => '2570/09/30', 'sort' => '-cid', 'page' => '2'];
            [$provider, $columns] = $this->provider($params);
            $controller = new Controller($id, $this->app);
            $this->app->controller = $controller;
            $html = $controller->renderPartial('index', [
                'dataProvider' => $provider,
                'columns' => $columns,
                'date1' => $params['date1'],
                'date2' => $params['date2'],
                'sql' => '<script>alert(1)</script>',
            ]);
            self::assertStringContainsString($title, $html);
            self::assertStringContainsString('แสดงรายการที่ <strong>11</strong>', $html);
            self::assertStringContainsString('aria-sort="descending"', $html);
            self::assertStringContainsString('name="date1" value="2569/10/01"', $html);
            self::assertStringContainsString('name="date2" value="2570/09/30"', $html);
            self::assertStringContainsString('date1=2569%2F10%2F01', $html);
            self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
            self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        }
        $js = implode("\n", $this->app->view->js[\yii\web\View::POS_READY]);
        self::assertStringContainsString('"language":"th"', $js);
        self::assertStringContainsString('"format":"yyyy/mm/dd"', $js);
    }

    public function testPageSizeShowAllAndExports(): void
    {
        [$provider, $columns] = $this->provider(['per-page' => '25', 'page' => '2']);
        self::assertCount(5, $provider->getModels());
        $csv = ClaimReportTable::export($provider, $columns, 'csv', 'opc')->content;
        self::assertStringContainsString('00026', $csv);
        self::assertStringNotContainsString('00025', $csv);

        [$provider, $columns] = $this->provider(['per-page' => 'all']);
        $provider->allModels[0]['name'] = '=1+1';
        self::assertCount(30, $provider->getModels());
        $csv = ClaimReportTable::export($provider, $columns, 'csv', 'opc')->content;
        self::assertStringContainsString("'=1+1", $csv);
        self::assertStringContainsString('00030', $csv);
        self::assertStringContainsString(',-12.50', $csv);
        $txt = ClaimReportTable::export($provider, $columns, 'txt', 'opc')->content;
        self::assertStringContainsString("'=1+1", $txt);
        $xlsx = ClaimReportTable::export($provider, $columns, 'xlsx', 'opc')->content;
        $path = tempnam(sys_get_temp_dir(), 'claim-report-');
        try {
            file_put_contents($path, $xlsx);
            $sheet = IOFactory::createReader('Xlsx')->load($path)->getActiveSheet();
            self::assertSame('00001', $sheet->getCell('A2')->getValue());
            self::assertSame('=1+1', $sheet->getCell('B2')->getValue());
            self::assertSame('s', $sheet->getCell('B2')->getDataType());
            self::assertSame(-12.5, $sheet->getCell('C2')->getValue());
            self::assertSame('n', $sheet->getCell('C2')->getDataType());
        } finally {
            unlink($path);
        }
    }

    public function testShowAllKeepsExistingTenThousandRowLimit(): void
    {
        $provider = new ArrayDataProvider(['allModels' => array_fill(0, 10001, ['cid' => '1'])]);
        $this->expectException(BadRequestHttpException::class);
        ClaimReportTable::configure($provider, ['per-page' => 'all']);
    }

    public function testControllersKeepTheirDateStatusAndFacilityFilters(): void
    {
        $db = $this->app->db;
        $db->createCommand('CREATE TABLE opdata (hospcode TEXT, FundHolderID TEXT, dateserv TEXT, op_pp_type TEXT, cid TEXT)')->execute();
        $db->createCommand('CREATE TABLE ipdata (hospcode TEXT, FundHolderID TEXT, dischartdate TEXT, cid TEXT)')->execute();
        foreach (['opdata' => 'dateserv', 'ipdata' => 'dischartdate'] as $table => $dateColumn) {
            foreach ([['00001', 'ccccc', 'C'], ['00001', '00001', 'A'], ['99999', 'ccccc', 'outside']] as [$hospital, $fund, $cid]) {
                $row = ['hospcode' => $hospital, 'FundHolderID' => $fund, $dateColumn => '2026-10-10', 'cid' => $cid];
                if ($table === 'opdata') {
                    $row['op_pp_type'] = 'op';
                }
                $db->createCommand()->insert($table, $row)->execute();
            }
        }

        foreach ([TestOpcController::class => 'C', TestOpaController::class => 'A', TestIpcController::class => 'C', TestIpaController::class => 'A'] as $class => $expected) {
            $controller = new $class('test', $this->app);
            $this->app->controller = $controller;
            $this->app->request->setQueryParams(['date1' => '2569/10/01', 'date2' => '2570/09/30']);
            $result = $controller->actionIndex();
            self::assertSame([$expected], array_column($result['dataProvider']->getModels(), 'cid'));

            $this->app->request->setQueryParams([]);
            $default = $controller->actionIndex();
            self::assertGreaterThan(2400, (int)substr($default['date1'], 0, 4));
            $this->app->request->setQueryParams(['date1' => $default['date1'], 'date2' => $default['date2']]);
            $resubmitted = $controller->actionIndex();
            self::assertSame(count($default['query']), count($resubmitted['query']));
        }
    }

    public function testMalformedDatesAreRejected(): void
    {
        $this->expectException(BadRequestHttpException::class);
        ClaimReportTable::validateDates("2569/1'/01", '2570/09/30');
    }
}
