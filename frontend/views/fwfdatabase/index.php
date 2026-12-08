<?php

use frontend\models\User;
use yii\helpers\Html;
use yii\widgets\LinkPager;

/** @var yii\web\View $this */
/** @var frontend\models\FwfdatabaseSearch $searchModel */
/** @var yii\data\ActiveDataProvider $dataProvider */

$session = Yii::$app->session;
$checklogin = User::findOne(['user' => $session['user']]);
if (!$checklogin) {
    echo "<script>window.location='index.php?r=site/login';</script>";
}

$this->title = 'ฐานข้อมูล FWF';
$this->params['breadcrumbs'][] = $this->title;

$columns = [
    'PeriodID' => 'รหัสงวด (PeriodID)',
    'PeriodStartDate' => 'วันที่เริ่มต้น (ค.ศ.)',
    'PeriodEndDate' => 'วันที่สิ้นสุด (ค.ศ.)',
    'CID' => 'เลขประจำตัว (CID)',
    'FundHolderID' => 'รหัสหน่วยบริการ (FundHolderID)',
    'fname' => 'ชื่อ',
    'lname' => 'นามสกุล',
    'timeregis' => 'ชื่องวด',
];
$models = $dataProvider->getModels();
$pagination = $dataProvider->getPagination();
$sort = $dataProvider->getSort();
$directions = $sort->getAttributeOrders();
$offset = $pagination === false ? 0 : $pagination->getOffset();
$total = (int)$dataProvider->getTotalCount();
$isShowAll = $pagination === false;
$currentPerPage = $isShowAll ? 'all' : (string)$pagination->getPageSize();
$queryParams = Yii::$app->request->queryParams;
$showAllRoute = array_merge(['index'], $queryParams, ['per-page' => 'all']);
$pagedRoute = array_merge(['index'], $queryParams);
unset($showAllRoute['page'], $pagedRoute['page'], $pagedRoute['per-page']);

$this->registerCss(<<<'CSS'
.fwf-page-card {
    background: #fff;
    border: 1px solid #dbe2ef;
    border-radius: 10px;
    box-shadow: 0 2px 8px rgba(15, 23, 42, .05);
    margin-bottom: 20px;
}
.fwf-card-header {
    padding: 16px 20px;
    border-bottom: 1px solid #e2e8f0;
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
}
.fwf-card-title { margin: 0; font-size: 1.2rem; font-weight: 700; color: #1a237e; }
.fwf-toolbar, .fwf-filter-buttons { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.fwf-filter-box { padding: 16px 20px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; }
.fwf-filter-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(175px, 1fr)); gap: 10px 12px; }
.fwf-filter-group label { display: block; font-size: .84rem; font-weight: 700; color: #334155; margin-bottom: 4px; }
.fwf-filter-group .form-control { height: 34px; padding: 4px 10px; font-size: .92rem; border-radius: 6px; border: 1px solid #cbd5e1; }
.fwf-filter-buttons { margin-top: 12px; }
.fwf-summary-bar {
    padding: 10px 20px;
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 10px;
    font-size: .92rem;
    color: #475569;
    border-bottom: 1px solid #eef2f7;
}
.fwf-table-wrap { width: 100%; overflow-x: auto; }
.fwf-table { width: 100%; border-collapse: collapse; font-size: .92rem; }
.fwf-table th {
    background: #1a237e;
    color: #fff;
    font-weight: 600;
    padding: 10px;
    white-space: nowrap;
    border-right: 1px solid rgba(255, 255, 255, .12);
    text-align: left;
}
.fwf-table th a { color: #fff; text-decoration: none; }
.fwf-table th a:hover, .fwf-table th a:focus-visible { color: #bae6fd; text-decoration: underline; }
.fwf-table td { padding: 9px 10px; border-bottom: 1px solid #e2e8f0; vertical-align: middle; white-space: nowrap; }
.fwf-table tbody tr:hover { background: #f1f5f9; }
.fwf-table .fwf-empty { padding: 36px 16px; text-align: center; color: #64748b; }
.fwf-footer { padding: 14px 20px; display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px; }
.fwf-footer .pagination { margin: 0; }
@media (max-width: 400px) {
    .fwf-filter-grid { grid-template-columns: 1fr; }
}
CSS);
?>

<div class="fwfdatabase-index fwf-page-card">
    <div class="fwf-card-header">
        <h1 class="fwf-card-title"><?= Html::encode($this->title) ?></h1>
        <div class="fwf-toolbar">
            <?php if ($isShowAll): ?>
                <?= Html::a('แบ่งหน้า (10 รายการ/หน้า)', $pagedRoute, ['class' => 'btn btn-sm btn-primary']) ?>
            <?php else: ?>
                <?= Html::a('แสดงทั้งหมด (' . number_format($total) . ' รายการ)', $showAllRoute, ['class' => 'btn btn-sm btn-default']) ?>
            <?php endif; ?>
            <?php if (Yii::$app->facilityAccess->isProvincialAdmin()): ?>
                <?= Html::a('ปรับปรุงข้อมูล', ['index'], [
                    'class' => 'btn btn-sm btn-warning',
                    'data' => ['method' => 'post', 'params' => ['chk' => 'checkdata']],
                ]) ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="fwf-filter-box">
        <?= Html::beginForm(['index'], 'get') ?>
        <?php if (is_string(Yii::$app->request->get($sort->sortParam))): ?>
            <?= Html::hiddenInput($sort->sortParam, Yii::$app->request->get($sort->sortParam)) ?>
        <?php endif; ?>
        <div class="fwf-filter-grid">
            <?php foreach ($columns as $attribute => $label): ?>
                <div class="fwf-filter-group">
                    <?= Html::activeLabel($searchModel, $attribute, ['label' => Html::encode($label)]) ?>
                    <?= Html::activeTextInput($searchModel, $attribute, [
                        'class' => 'form-control',
                        'placeholder' => in_array($attribute, ['PeriodStartDate', 'PeriodEndDate'], true) ? 'YYYY-MM-DD' : $label,
                    ]) ?>
                </div>
            <?php endforeach; ?>
            <div class="fwf-filter-group">
                <?= Html::label('จำนวนแสดงต่อหน้า', 'fwf-per-page') ?>
                <?= Html::dropDownList('per-page', $currentPerPage, [
                    '10' => '10 รายการ/หน้า',
                    '25' => '25 รายการ/หน้า',
                    '50' => '50 รายการ/หน้า',
                    '100' => '100 รายการ/หน้า',
                    'all' => 'แสดงทั้งหมดในหน้าเดียว',
                ], ['id' => 'fwf-per-page', 'class' => 'form-control']) ?>
            </div>
        </div>
        <div class="fwf-filter-buttons">
            <?= Html::submitButton('ค้นหาข้อมูล', ['class' => 'btn btn-primary btn-sm']) ?>
            <?= Html::a('ล้างตัวกรอง', ['index'], ['class' => 'btn btn-default btn-sm']) ?>
        </div>
        <?= Html::endForm() ?>
    </div>

    <div class="fwf-summary-bar">
        <div>
            <?php if ($total > 0): ?>
                แสดงรายการที่ <strong><?= number_format($offset + 1) ?></strong>
                ถึง <strong><?= number_format($offset + count($models)) ?></strong>
                จากทั้งหมด <strong><?= number_format($total) ?></strong> รายการ
                <?= $isShowAll ? ' (โหมดแสดงทั้งหมด)' : '' ?>
            <?php else: ?>
                ไม่พบรายการข้อมูลตามเงื่อนไขที่ค้นหา
            <?php endif; ?>
        </div>
        <div>คลิกที่ชื่อคอลัมน์เพื่อเรียงลำดับข้อมูล</div>
    </div>

    <div class="fwf-table-wrap" role="region" aria-label="ตารางข้อมูล FWF" tabindex="0">
        <table class="fwf-table">
            <caption class="sr-only">ข้อมูล FWF</caption>
            <thead>
                <tr>
                    <th scope="col">#</th>
                    <?php foreach ($columns as $attribute => $label): ?>
                        <?php $direction = $directions[$attribute] ?? null; ?>
                        <th scope="col"<?= $direction === null ? '' : ' aria-sort="' . ($direction === SORT_ASC ? 'ascending' : 'descending') . '"' ?>>
                            <?= $sort->link($attribute, ['label' => Html::encode($label)]) ?>
                        </th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (!$models): ?>
                    <tr><td colspan="<?= count($columns) + 1 ?>" class="fwf-empty">ไม่พบข้อมูลตามเงื่อนไขที่ระบุ</td></tr>
                <?php endif; ?>
                <?php foreach ($models as $index => $model): ?>
                    <tr>
                        <td><?= number_format($offset + $index + 1) ?></td>
                        <?php foreach ($columns as $attribute => $label): ?>
                            <td><?= Html::encode($model->$attribute) ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="fwf-footer">
        <span>ประมวลผล ณ <?= Html::encode(date('Y-m-d H:i:s')) ?></span>
        <?php if ($pagination !== false && $pagination->getPageCount() > 1): ?>
            <?= LinkPager::widget([
                'pagination' => $pagination,
                'firstPageLabel' => 'หน้าแรก',
                'lastPageLabel' => 'หน้าสุดท้าย',
                'prevPageLabel' => '« ก่อนหน้า',
                'nextPageLabel' => 'ถัดไป »',
                'maxButtonCount' => 7,
            ]) ?>
        <?php endif; ?>
    </div>
</div>
