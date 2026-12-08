<?php

namespace frontend\tests\unit\components;

use frontend\controllers\FwfdatabaseController;
use frontend\models\FwfdatabaseSearch;
use PHPUnit\Framework\TestCase;
use Yii;
use yii\web\Application;
use yii\web\Session;

class FwfdatabaseIndexErrorHandler extends \yii\web\ErrorHandler
{
    public function register()
    {
    }
}

class FwfdatabaseIndexFacilityAccess
{
    public $admin = false;

    public function isProvincialAdmin(): bool
    {
        return $this->admin;
    }
}

class FwfdatabaseIndexTest extends TestCase
{
    private $oldApp;
    private $oldAliases;
    private $app;
    private $controller;

    protected function setUp(): void
    {
        $this->oldApp = Yii::$app;
        foreach (['@app', '@runtime', '@webroot', '@web'] as $alias) {
            $this->oldAliases[$alias] = Yii::getAlias($alias, false);
        }
        $this->app = new Application([
            'id' => 'fwfdatabase-index-test',
            'basePath' => dirname(__DIR__, 3),
            'vendorPath' => dirname(__DIR__, 4) . '/vendor',
            'components' => [
                'db' => ['class' => \yii\db\Connection::class, 'dsn' => 'sqlite::memory:'],
                'errorHandler' => ['class' => FwfdatabaseIndexErrorHandler::class],
                'request' => [
                    'class' => \yii\web\Request::class,
                    'scriptUrl' => '/index.php',
                    'hostInfo' => 'http://localhost',
                    'url' => '/index.php?r=fwfdatabase/index',
                ],
            ],
        ]);
        $session = $this->createStub(Session::class);
        $session->method('offsetGet')->willReturn('tester');
        $this->app->set('session', $session);
        $this->app->set('facilityAccess', new FwfdatabaseIndexFacilityAccess());
        $this->app->db->createCommand('CREATE TABLE user (id INTEGER PRIMARY KEY, user TEXT)')->execute();
        $this->app->db->createCommand()->insert('user', ['id' => 1, 'user' => 'tester'])->execute();
        $this->app->db->createCommand(
            'CREATE TABLE fwfdatabase (fwfid INTEGER PRIMARY KEY, PeriodID TEXT, PeriodStartDate TEXT, PeriodEndDate TEXT, CID TEXT, FundHolderID TEXT, fname TEXT, lname TEXT, timeregis TEXT, exsfile TEXT)'
        )->execute();
        for ($i = 1; $i <= 12; $i++) {
            $this->app->db->createCommand()->insert('fwfdatabase', [
                'fwfid' => $i,
                'PeriodID' => 'period',
                'PeriodStartDate' => '2025-01-01',
                'PeriodEndDate' => '2025-12-31',
                'CID' => (string)$i,
                'FundHolderID' => '00001',
                'fname' => $i === 1 ? '<script>alert(1)</script>' : 'Name ' . $i,
                'lname' => 'Test',
                'timeregis' => 'year',
            ])->execute();
        }
        $this->controller = new FwfdatabaseController('fwfdatabase', $this->app);
        $this->app->controller = $this->controller;
    }

    protected function tearDown(): void
    {
        Yii::$app = $this->oldApp;
        foreach ($this->oldAliases as $alias => $value) {
            Yii::setAlias($alias, $value === false ? null : $value);
        }
    }

    private function renderIndex(array $params): string
    {
        $this->app->request->setQueryParams($params);
        $search = new FwfdatabaseSearch();
        $provider = $search->search($params);
        $provider->id = null;
        return $this->controller->renderPartial('index', [
            'searchModel' => $search,
            'dataProvider' => $provider,
        ]);
    }

    public function testFilteringSortingAndPagination(): void
    {
        $html = $this->renderIndex([
            'FwfdatabaseSearch' => ['PeriodID' => 'period'],
            'sort' => '-fwfid',
            'page' => 2,
        ]);

        self::assertStringContainsString('แสดงรายการที่ <strong>11</strong>', $html);
        self::assertStringContainsString('ถึง <strong>12</strong>', $html);
        self::assertStringContainsString('name="FwfdatabaseSearch[PeriodID]" value="period"', $html);
        self::assertStringContainsString('name="sort" value="-fwfid"', $html);
        self::assertStringContainsString('FwfdatabaseSearch%5BPeriodID%5D=period', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    public function testEmptyFilteredResults(): void
    {
        $html = $this->renderIndex(['FwfdatabaseSearch' => ['CID' => 'not-found']]);
        self::assertStringContainsString('ไม่พบข้อมูล', $html);
        self::assertStringContainsString('name="FwfdatabaseSearch[CID]" value="not-found"', $html);
    }

    public function testColumnSortAndExactDateFilter(): void
    {
        $html = $this->renderIndex([
            'FwfdatabaseSearch' => ['PeriodStartDate' => '2025-01-01'],
            'sort' => '-fname',
        ]);
        self::assertStringContainsString('แสดงรายการที่ <strong>1</strong>', $html);
        self::assertStringContainsString('ถึง <strong>10</strong>', $html);
        self::assertStringContainsString('aria-sort="descending"', $html);
        self::assertLessThan(strpos($html, 'Name 8'), strpos($html, 'Name 9'));
        self::assertStringContainsString('FwfdatabaseSearch%5BPeriodStartDate%5D=2025-01-01', $html);
    }

    public function testPageSizeAndShowAllPreserveFilters(): void
    {
        for ($i = 13; $i <= 30; $i++) {
            $this->app->db->createCommand()->insert('fwfdatabase', [
                'fwfid' => $i,
                'PeriodID' => 'period',
                'fname' => 'Name ' . $i,
            ])->execute();
        }
        $params = ['FwfdatabaseSearch' => ['PeriodID' => 'period'], 'sort' => '-fname', 'per-page' => '25'];
        $html = $this->renderIndex($params);
        self::assertStringContainsString('ถึง <strong>25</strong>', $html);
        self::assertStringContainsString('จากทั้งหมด <strong>30</strong>', $html);
        self::assertStringContainsString('value="25" selected', $html);
        self::assertStringContainsString('per-page=all', $html);
        self::assertStringContainsString('FwfdatabaseSearch%5BPeriodID%5D=period', $html);

        $params['page'] = 2;
        $html = $this->renderIndex($params);
        self::assertStringContainsString('แสดงรายการที่ <strong>26</strong>', $html);
        self::assertStringContainsString('ถึง <strong>30</strong>', $html);

        $params['per-page'] = 'all';
        $html = $this->renderIndex($params);
        self::assertStringContainsString('โหมดแสดงทั้งหมด', $html);
        self::assertStringContainsString('ถึง <strong>30</strong>', $html);
        self::assertStringContainsString('แบ่งหน้า (10 รายการ/หน้า)', $html);
        self::assertStringContainsString('value="all" selected', $html);
        self::assertStringContainsString('name="sort" value="-fname"', $html);
        self::assertStringNotContainsString('class="pagination"', $html);
    }

    public function testUpdateButtonRemainsRestrictedToProvincialAdmins(): void
    {
        self::assertStringNotContainsString('ปรับปรุงข้อมูล', $this->renderIndex([]));
        $this->app->facilityAccess->admin = true;
        $html = $this->renderIndex([]);
        self::assertStringContainsString('ปรับปรุงข้อมูล', $html);
        self::assertStringContainsString('data-method="post"', $html);
        self::assertStringContainsString('checkdata', $html);
    }
}
