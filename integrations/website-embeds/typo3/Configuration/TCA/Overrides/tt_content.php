<?php

defined('TYPO3') || die();

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

$labels = 'LLL:EXT:clubunio_embed/Resources/Private/Language/locallang.xlf:';

ExtensionManagementUtility::addTCAcolumns('tt_content', [
    'tx_clubunio_embed_url' => ['label' => $labels.'url', 'config' => ['type' => 'input', 'max' => 512, 'required' => true]],
    'tx_clubunio_embed_height' => ['label' => $labels.'height', 'config' => ['type' => 'number', 'range' => ['lower' => 220, 'upper' => 1600], 'default' => 480]],
]);
ExtensionManagementUtility::addTcaSelectItem('tt_content', 'CType', [
    'label' => $labels.'title',
    'description' => $labels.'description',
    'value' => 'clubunio_embed',
    'group' => 'special',
]);
$GLOBALS['TCA']['tt_content']['types']['clubunio_embed']['showitem'] =
    '--div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:general, --palette--;;general, header, tx_clubunio_embed_url, tx_clubunio_embed_height, --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:access, --palette--;;hidden, --palette--;;access';
