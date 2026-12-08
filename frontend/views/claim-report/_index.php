<?php

use karatae99\datepicker\DatePicker;
use yii\helpers\Html;
use yii\helpers\Inflector;
use yii\helpers\Url;
use yii\widgets\ActiveForm;
use yii\widgets\LinkPager;

/** @var yii\web\View $this */
/** @var yii\data\ArrayDataProvider $dataProvider */
/** @var string $title */
/** @var array $columns */

$this->title = $title;
$this->params['breadcrumbs'][] = $title;
$this->registerCssFile('@web/css/claim-report.css?v=' . filemtime(Yii::getAlias('@webroot/css/claim-report.css')));
$models = array_values($dataProvider->getModels());
$pagination = $dataProvider->getPagination();
$sort = $dataProvider->getSort();
$directions = $sort->getAttributeOrders();
$total = $dataProvider->getTotalCount();
$offset = $pagination === false ? 0 : $pagination->getOffset();
$showAll = $pagination === false;
$perPage = $showAll ? 'all' : (string)$pagination->getPageSize();
$showAllUrl = Url::current(['per-page' => 'all', 'page' => null, 'export' => null]);
$pagedUrl = Url::current(['per-page' => null, 'page' => null, 'export' => null]);
?>
<div class="claim-report">
    <div class="claim-report-header">
        <h1><?= Html::encode($title) ?></h1>
        <div class="claim-report-toolbar">
            <?php if ($showAll): ?>
                <?= Html::a('แบ่งหน้า (10 รายการ/หน้า)', $pagedUrl, ['class' => 'btn btn-sm btn-primary']) ?>
            <?php elseif ($total <= 10000): ?>
                <?= Html::a('แสดงทั้งหมด (' . number_format($total) . ' รายการ)', $showAllUrl, [
                    'class' => 'btn btn-sm btn-default',
                    'data' => $total > 500 ? ['confirm' => 'มีข้อมูล ' . number_format($total) . ' รายการ ต้องการแสดงทั้งหมดหรือไม่?'] : [],
                ]) ?>
            <?php endif; ?>
            <?php if ($total > 0): ?>
                <div class="btn-group">
                    <button type="button" class="btn btn-sm btn-default dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        ส่งออกแถวที่แสดง <span class="caret"></span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-right">
                        <?php foreach (['csv' => 'CSV', 'xlsx' => 'Excel', 'txt' => 'Text'] as $format => $label): ?>
                            <li><?= Html::a(Html::encode($label), Url::current(['export' => $format])) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="claim-report-filters">
        <?php ActiveForm::begin(['action' => ['index'], 'method' => 'get']); ?>
        <?php if (is_string(Yii::$app->request->get($sort->sortParam))): ?>
            <?= Html::hiddenInput($sort->sortParam, Yii::$app->request->get($sort->sortParam)) ?>
        <?php endif; ?>
        <div class="claim-report-filter-grid">
            <?php foreach (['date1' => ['วันที่เริ่มต้น', $date1], 'date2' => ['วันที่สิ้นสุด', $date2]] as $name => [$label, $value]): ?>
                <div class="claim-report-filter">
                    <?= Html::label($label, 'claim-report-' . $name) ?>
                    <?= DatePicker::widget([
                        'name' => $name,
                        'value' => $value,
                        'options' => ['id' => 'claim-report-' . $name],
                        'template' => '{addon}{input}',
                        'language' => 'th',
                        'clientOptions' => ['autoclose' => true, 'format' => 'yyyy/mm/dd'],
                    ]) ?>
                </div>
            <?php endforeach; ?>
            <div class="claim-report-filter">
                <?= Html::label('จำนวนแสดงต่อหน้า', 'claim-report-per-page') ?>
                <?= Html::dropDownList('per-page', $perPage, [
                    '10' => '10 รายการ/หน้า',
                    '25' => '25 รายการ/หน้า',
                    '50' => '50 รายการ/หน้า',
                    '100' => '100 รายการ/หน้า',
                ] + ($total <= 10000 ? ['all' => 'แสดงทั้งหมดในหน้าเดียว'] : []), [
                    'id' => 'claim-report-per-page',
                    'class' => 'form-control',
                ]) ?>
            </div>
        </div>
        <div class="claim-report-filter-actions">
            <?= Html::submitButton('ค้นหาข้อมูล', ['class' => 'btn btn-primary btn-sm']) ?>
            <?= Html::a('ล้างตัวกรอง', ['index'], ['class' => 'btn btn-default btn-sm']) ?>
        </div>
        <?php ActiveForm::end(); ?>
    </div>

    <div class="claim-report-summary">
        <div>
            <?php if ($total): ?>
                แสดงรายการที่ <strong><?= number_format($offset + 1) ?></strong>
                ถึง <strong><?= number_format($offset + count($models)) ?></strong>
                จากทั้งหมด <strong><?= number_format($total) ?></strong> รายการ
                <?= $showAll ? ' (โหมดแสดงทั้งหมด)' : '' ?>
            <?php else: ?>
                ไม่พบรายการข้อมูลตามเงื่อนไขที่ค้นหา
            <?php endif; ?>
        </div>
        <div>คลิกที่ชื่อคอลัมน์เพื่อเรียงลำดับข้อมูล</div>
    </div>

    <div class="claim-report-table-wrap" role="region" aria-label="ตาราง<?= Html::encode($title) ?>" tabindex="0">
        <table class="claim-report-table">
            <caption class="sr-only"><?= Html::encode($title) ?></caption>
            <thead>
                <tr>
                    <th scope="col">#</th>
                    <?php foreach ($columns as $column): ?>
                        <?php $direction = $directions[$column] ?? null; ?>
                        <th scope="col"<?= $direction === null ? '' : ' aria-sort="' . ($direction === SORT_ASC ? 'ascending' : 'descending') . '"' ?>>
                            <?= $sort->link($column, ['label' => Html::encode(Inflector::camel2words($column))]) ?>
                        </th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (!$models): ?>
                    <tr><td class="claim-report-empty" colspan="<?= count($columns) + 1 ?>">ไม่พบข้อมูลตามเงื่อนไขที่ระบุ</td></tr>
                <?php endif; ?>
                <?php foreach ($models as $index => $row): ?>
                    <tr>
                        <td><?= number_format($offset + $index + 1) ?></td>
                        <?php foreach ($columns as $column): ?>
                            <td><?= Html::encode($row[$column] ?? '') ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="claim-report-footer">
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
<details class="claim-report-sql">
    <summary>code sql</summary>
    <pre><?= Html::encode($sql) ?></pre>
</details>
