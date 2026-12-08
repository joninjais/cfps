<?php

namespace frontend\models;

use Yii;
use yii\base\Model;
use yii\data\ActiveDataProvider;
use frontend\models\Fwfdatabase;

/**
 * FwfdatabaseSearch represents the model behind the search form of `frontend\models\Fwfdatabase`.
 */
class FwfdatabaseSearch extends Fwfdatabase
{
    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['fwfid'], 'integer'],
            [['PeriodID', 'PeriodStartDate', 'PeriodEndDate', 'CID', 'FundHolderID', 'fname', 'lname', 'timeregis','exsfile'], 'safe'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function scenarios()
    {
        // bypass scenarios() implementation in the parent class
        return Model::scenarios();
    }

    /**
     * Creates data provider instance with search query applied
     *
     * @param array $params
     *
     * @return ActiveDataProvider
     */
    public function search($params)
    {
        $query = Fwfdatabase::find();

        // Yii::$app->facilityAccess->scopeQuery($query, 'FundHolderID');

        $perPage = $params['per-page'] ?? null;
        $dataProvider = new ActiveDataProvider([
            'query' => $query,
            'pagination' => $perPage === 'all' ? false : [
                'defaultPageSize' => 10,
                'pageSizeLimit' => [1, 100],
            ],
        ]);

        $this->load($params);

        if (!$this->validate()) {
            // uncomment the following line if you do not want to return any records when validation fails
            // $query->where('0=1');
            return $dataProvider;
        }

        // grid filtering conditions
        $query->andFilterWhere([
            'fwfid' => $this->fwfid,
            'PeriodStartDate' => $this->PeriodStartDate,
            'PeriodEndDate' => $this->PeriodEndDate,
        ]);

        $query->andFilterWhere(['like', 'PeriodID', $this->PeriodID])
            ->andFilterWhere(['like', 'CID', $this->CID])
            ->andFilterWhere(['like', 'FundHolderID', $this->FundHolderID])
            ->andFilterWhere(['like', 'fname', $this->fname])
            ->andFilterWhere(['like', 'lname', $this->lname])
            ->andFilterWhere(['like', 'timeregis', $this->timeregis])
            ->andFilterWhere(['like', 'exsfile', $this->exsfile]);

        return $dataProvider;
    }
}
