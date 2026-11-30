<?php
/**
 * SS User Import Export plugin for Craft CMS 4.x / 5.x
 *
 * This plugin help new user import using csv and export user into the csv file.
 *
 * @link      http://www.systemseeders.com/
 * @copyright Copyright (c) 2020 ssplugin
 */

namespace ssplugin\ssuserimportexport\controllers;

use Craft;
use craft\base\ElementInterface;
use craft\elements\db\ElementQueryInterface;
use craft\elements\User;
use craft\fields\data\OptionData;
use craft\helpers\FileHelper;
use craft\helpers\MoneyHelper;
use craft\helpers\UrlHelper;
use craft\web\Controller;
use DateTimeInterface;
use Money\Money;
use Stringable;
use Throwable;
use yii\web\Response;

/**
 * Export Controller
 *
 * Every action is restricted to control panel requests by logged-in admins.
 *
 * @author    ssplugin
 * @package   SsUserImportExport
 * @since     1.0.0
 */
class ExportController extends Controller
{
    /**
     * Statuses the export form offers.
     */
    private const STATUSES = ['active', 'pending', 'suspended', 'locked'];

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
        // `false` keeps exports possible when allowAdminChanges is disabled.
        $this->requireAdmin(false);

        return true;
    }

    /**
     * Export screen.
     */
    public function actionIndex(): Response
    {
        return $this->renderTemplate('ss-user-import-export/tab/export');
    }

    /**
     * Streams the selected users as a CSV download.
     */
    public function actionExportUser(): Response
    {
        $this->requirePostRequest();

        $exportUrl = UrlHelper::cpUrl('ss-user-import-export');

        if ($this->_isSoloEdition()) {
            Craft::$app->getSession()->setError('Craft Pro is required.');
            return $this->redirect($exportUrl);
        }

        $request = $this->request;

        // Only accept the statuses the form offers; default to all of them.
        $statuses = array_values(array_intersect(
            (array)$request->getBodyParam('status', []),
            self::STATUSES
        ));
        if (empty($statuses)) {
            $statuses = self::STATUSES;
        }

        $query = User::find()->status($statuses)->limit(null);

        $groupIds = array_values(array_filter(
            array_map('intval', (array)$request->getBodyParam('userGroup', []))
        ));
        if (!empty($groupIds)) {
            $query->groupId($groupIds);
        }

        // Only accept handles that exist in the user field layout.
        $fieldHandles = array_values(array_intersect(
            (array)$request->getBodyParam('userfields', []),
            $this->_userFieldHandles()
        ));

        if (!$query->exists()) {
            Craft::$app->getSession()->setError('Could not found user.');
            return $this->redirect($exportUrl);
        }

        $stream = fopen('php://temp', 'r+');

        $this->_writeRow($stream, array_merge(
            ['username', 'email', 'group', 'firstname', 'lastname', 'status'],
            $fieldHandles
        ));

        /** @var User $user */
        foreach ($query->each(100) as $user) {
            $groups = $user->getGroups();

            if (!empty($groups)) {
                $group = $groups[0]->handle;
            } elseif ($user->admin) {
                $group = 'admin';
            } else {
                $group = '';
            }

            $row = [
                $user->username,
                $user->email,
                $group,
                $user->firstName,
                $user->lastName,
                $user->getStatus(),
            ];

            foreach ($fieldHandles as $handle) {
                $row[] = $this->_fieldValueToString($user, $handle);
            }

            $this->_writeRow($stream, $row);
        }

        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);

        $filename = $this->_filename((string)$request->getBodyParam('filename', ''));

        $response = $this->response;
        $response->format = Response::FORMAT_RAW;
        $response->content = $contents;
        $response->setDownloadHeaders($filename, 'text/csv');

        return $response;
    }

    /**
     * Writes one CSV row, neutralising spreadsheet formula injection.
     *
     * @param resource $stream
     */
    private function _writeRow($stream, array $row): void
    {
        $row = array_map(function($cell): string {
            $cell = (string)$cell;

            // Cells starting with these characters are executed as formulas by Excel / Sheets.
            if ($cell !== '' && !is_numeric($cell) && in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                $cell = "'" . $cell;
            }

            return $cell;
        }, $row);

        fputcsv($stream, $row, ',', '"', '\\');
    }

    /**
     * Converts any custom field value into a CSV-safe string.
     */
    private function _fieldValueToString(User $user, string $handle): string
    {
        try {
            $value = $user->getFieldValue($handle);
        } catch (Throwable) {
            return '';
        }

        return $this->_valueToString($value);
    }

    private function _valueToString(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_scalar($value)) {
            return (string)$value;
        }

        // Dropdown / Radio Buttons (SingleOptionFieldData extends OptionData).
        if ($value instanceof OptionData) {
            return (string)$value->value;
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        if ($value instanceof Money) {
            return (string)(MoneyHelper::toString($value) ?: '');
        }

        // Relation fields (Entries, Assets, Categories, Users, Tags).
        if ($value instanceof ElementQueryInterface) {
            $value = $value->all();
        }

        // Checkboxes / Multi-select (MultiOptionsFieldData), eager-loaded relations, collections.
        if (is_iterable($value)) {
            $items = [];
            foreach ($value as $item) {
                if ($item instanceof OptionData) {
                    $items[] = (string)$item->value;
                } elseif ($item instanceof ElementInterface) {
                    $items[] = (string)$item;
                } elseif (is_scalar($item) || $item instanceof Stringable) {
                    $items[] = (string)$item;
                } else {
                    // Table field rows and other structured values.
                    $items[] = json_encode($item);
                }
            }

            return implode(',', $items);
        }

        if ($value instanceof Stringable) {
            return (string)$value;
        }

        return (string)json_encode($value);
    }

    /**
     * Custom field handles from the user field layout.
     *
     * @return string[]
     */
    private function _userFieldHandles(): array
    {
        $layout = Craft::$app->getFields()->getLayoutByType(User::class);

        if (!$layout) {
            return [];
        }

        return array_map(fn($field) => $field->handle, $layout->getCustomFields());
    }

    private function _filename(string $name): string
    {
        $name = trim($name);
        $name = $name !== '' ? FileHelper::sanitizeFilename($name, ['asciiOnly' => true]) : '';

        if ($name === '') {
            $name = 'registered_users';
        }

        return preg_replace('/\.csv$/i', '', $name) . '.csv';
    }

    /**
     * Exports need user groups, which Solo doesn't have.
     * Craft 5 exposes the edition as an enum; Craft 4 as an int.
     */
    private function _isSoloEdition(): bool
    {
        if (class_exists(\craft\enums\CmsEdition::class)) {
            return Craft::$app->edition === \craft\enums\CmsEdition::Solo;
        }

        return Craft::$app->getEdition() === Craft::Solo;
    }
}
