<?php

namespace backend\controllers;

use Yii;
use yii\web\Controller;
use yii\web\Response;

/** Swagger UI for the auth API. */
class ApiDocsController extends Controller
{
    public function actionIndex()
    {
        Yii::$app->response->format = Response::FORMAT_RAW;
        Yii::$app->response->headers->set('Content-Type', 'text/html; charset=UTF-8');
        return file_get_contents(Yii::getAlias('@backend/web/api-docs/index.html'));
    }

    public function actionSpec()
    {
        Yii::$app->response->format = Response::FORMAT_RAW;
        Yii::$app->response->headers->set('Content-Type', 'application/yaml; charset=UTF-8');
        return file_get_contents(Yii::getAlias('@backend/web/api-docs/openapi.yaml'));
    }
}
