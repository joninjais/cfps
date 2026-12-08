<?= $this->render('//claim-report/_index', [
    'title' => 'ข้อมูล OP (A)',
    'dataProvider' => $dataProvider,
    'columns' => $columns,
    'date1' => $date1,
    'date2' => $date2,
    'sql' => $sql,
]) ?>
