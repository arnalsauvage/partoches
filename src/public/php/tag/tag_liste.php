<?php
/**
 * CONTRÔLEUR : tag_liste.php
 * Page publique d'exploration des tags par catégorie + création (éditeur) + renommage/édition/suppression (admin).
 */

require_once file_exists(dirname(__DIR__, 3) . '/autoload.php')
    ? dirname(__DIR__, 3) . '/autoload.php'
    : dirname(__DIR__, 2) . '/autoload.php';
require_once LIB_DIR . '/utilssi.php';
$pasDeMenu = true;
require_once PHP_DIR . '/navigation/menu.php';
require_once __DIR__ . '/TagRepository.php';
require_once __DIR__ . '/TagService.php';
require_once __DIR__ . '/TagListeRenderer.php';

$onlyPublished = TagService::shouldFilterPublishedOnly();
$allTags = TagRepository::findAllWithCounts($onlyPublished);
$groupedTags = TagService::groupTagsByCategory($allTags, true);
$canEditTags = TagService::canEditTags();
$canAdminTags = TagService::canAdminTags();
$editTagId = (isset($_GET['edit']) && is_numeric($_GET['edit'])) ? (int)$_GET['edit'] : 0;

$viewData = [
    'totalTags'     => count($allTags),
    'groupedTags'   => $groupedTags,
    'categories'    => TagService::CATEGORIES,
    'palette'       => TagService::PASTEL_PALETTE,
    'defaultColors' => TagService::CATEGORY_DEFAULT_COLORS,
    'canEditTags'   => $canEditTags,
    'canAdminTags'  => $canAdminTags,
    'editTagId'     => $editTagId,
];

echo envoieHead('Tags', '');
echo $MENU_HTML;
echo TagListeRenderer::render($viewData);
echo envoieFooter();
