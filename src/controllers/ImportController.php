<?php
/**
 * SS User Import Export plugin for Craft CMS 5.x
 *
 * This plugin help new user import using csv and export user into the csv file.
 *
 * @link      http://www.systemseeders.com/
 * @copyright Copyright (c) 2020 ssplugin
 */

namespace ssplugin\ssuserimportexport\controllers;

use Craft;
use craft\helpers\UrlHelper;
use craft\web\Controller;
use craft\web\UploadedFile;
use ssplugin\ssuserimportexport\models\SsUserImportExportModel;
use ssplugin\ssuserimportexport\SsUserImportExport;
use yii\web\Response;

/**
 * Import Controller
 *
 * Every action is restricted to control panel requests by logged-in admins.
 *
 * @author    ssplugin
 * @package   SsUserImportExport
 * @since     1.0.0
 */
class ImportController extends Controller
{    
    /**
     * No anonymous access to any action in this controller.
     */
    protected array|int|bool $allowAnonymous = self::ALLOW_ANONYMOUS_NEVER;

    /**
     * @inheritdoc
     */
    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }

        $this->requireCpRequest();
        // `false` keeps imports possible when allowAdminChanges is disabled (since 1.0.3).
        $this->requireAdmin(false);

        return true;
    }

    /**
     * CSV upload screen.
     */
    public function actionIndex(): Response
    {
        return $this->renderTemplate('ss-user-import-export/tab/import');
    }

    /**
     * Field mapping screen.
     */
    public function actionElementMap(): Response
    {
        return $this->renderTemplate('ss-user-import-export/tab/element-map');
    }
    
    /**
     * Stores an uploaded CSV so it can be mapped.
     */
    public function actionImportUser(): Response
    {       
        $this->requirePostRequest();

        $importUrl = UrlHelper::cpUrl('ss-user-import-export/import');

        if (!$this->_isProEdition()) {
            Craft::$app->getSession()->setError('Craft Pro is required.');
            return $this->redirect($importUrl);
        }

        $file = UploadedFile::getInstanceByName('file');

        if (!$file || strtolower($file->getExtension()) !== 'csv') {
            Craft::$app->getSession()->setError('Please choose a CSV file..');
            return $this->redirect($importUrl);
        }

        $handle = fopen($file->tempName, 'r');

        if ($handle === false) {
            Craft::$app->getSession()->setError('Could not read the uploaded file.');
            return $this->redirect($importUrl);
        }

        $header = null;
        $data = [];

        while (($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            if ($header === null) {
                // Strip the UTF-8 BOM that Excel adds, otherwise the first column never maps.
                if (isset($row[0])) {
                    $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', $row[0]);
                }
                $header = $row;
                continue;
            }

            if (count($header) === count($row)) {
                $data[] = array_combine($header, $row);
            }
        }

        fclose($handle);

        if (empty($data) || empty($header)) {
            Craft::$app->getSession()->setError('CSV file data is not valid format');
            return $this->redirect($importUrl);
        }

        $service = SsUserImportExport::getInstance()->ssuserimportservice;
        $existing = $service->getImportData();
        $record = ($existing && !empty($existing->response_data)) ? $existing : new SsUserImportExportModel();

        $record->response_data = json_encode($data);
        $record->response_header = json_encode($header);
        $record->lastUpFile = $file->name;

        if (!$record->validate() || !$service->saveImportData($record)) {
            Craft::$app->getSession()->setError('Failed to upload file');
            return $this->redirect($importUrl);
        }

        Craft::$app->getSession()->setNotice('File uploaded successfully');
        return $this->redirect(UrlHelper::cpUrl('ss-user-import-export/import/element-map'));
    }

    /**
     * Creates users from the stored CSV using the submitted field mapping.
     */
    public function actionUserImport(): Response
    {  
        $this->requirePostRequest();

        $mapUrl = UrlHelper::cpUrl('ss-user-import-export/import/element-map');

        if (!$this->_isProEdition()) {
            Craft::$app->getSession()->setError('Craft Pro is required.');
            return $this->redirect($mapUrl);
        }

        $request = $this->request->getBodyParams();

        if (empty($request['field']['username']) || empty($request['field']['email'])) {
            Craft::$app->getSession()->setError('Username and Email are required.');
            return $this->redirect($mapUrl);
        }

        if (empty($request['field']['usergroup']) && empty($request['field']['default_group'])) {
            Craft::$app->getSession()->setError('User Group is required.');
            return $this->redirect($mapUrl);
        }

        // The service sets the success / error flash message itself.
        SsUserImportExport::$plugin->ssUserImportExportService->importUser($request);

        return $this->redirect($mapUrl);
    }

    /**
     * User groups (and so this importer) need Craft Pro.
     * Craft 5 exposes the edition as an enum; Craft 4 as an int.
     */
    private function _isProEdition(): bool
    {
        if (class_exists(\craft\enums\CmsEdition::class)) {
            return Craft::$app->edition === \craft\enums\CmsEdition::Pro;
        }

        return Craft::$app->getEdition() === Craft::Pro;
    }
}   
