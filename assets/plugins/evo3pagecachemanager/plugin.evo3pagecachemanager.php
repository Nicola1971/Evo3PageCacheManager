<?php
/**
 * Evo3PageCacheManager 1.0.0
 *
 * Saves a document without clearing the cached pages of the whole site.
 * Evolution CMS 3.1 Community Edition and 3.5
 *
 * Events: OnDocFormRender, OnDocFormSave, OnDocFormDelete
 *
 * @license http://www.gnu.org/copyleft/gpl.html GNU Public License (GPL)
 */

if (!defined('MODX_BASE_PATH')) {
    die('Unauthorized access.');
}

$evtName = $modx->event->name;
if (!in_array($evtName, ['OnDocFormRender', 'OnDocFormSave', 'OnDocFormDelete'], true)) {
    return;
}

// Converts "1, 2,,3" into [1, 2, 3]: integers > 0 only, no duplicates
$toIds = static function ($list) {
    $ids = array_filter(array_map('intval', explode(',', (string)$list)), static fn($v) => $v > 0);
    return array_values(array_unique($ids));
};

$alwaysDelete_docs      = $toIds($alwaysDelete_docs ?? '');
$alwaysDelete_templates = $toIds($alwaysDelete_templates ?? '');
$exclude_docs           = $toIds($exclude_docs ?? '');
$exclude_templates      = $toIds($exclude_templates ?? '');
$debug_enabled          = (string)($Debug ?? 'no') === 'yes';

$id = (int)($id ?? 0);

// "Clear cache" unchecked: the core also skips the rebuild of the page index and of the publishing
// schedule, and keeps the data cache (cached snippets, hidden aliases). Do all of this here, as the
// core does on a normal save, but leave the cached pages alone. This comes before the exclusions,
// which only concern cached pages.
if ($evtName === 'OnDocFormSave' && $id > 0 && isset($_POST['syncsite']) && (int)$_POST['syncsite'] === 0) {
    \Illuminate\Support\Facades\Cache::flush();

    $refresh = static function () use ($modx) {
        $schedule_file = $modx->getSitePublishingFilePath();

        $sync = new \EvolutionCMS\Legacy\Cache();
        $sync->setCachepath($modx->bootstrapPath());
        $sync->setReport(false);
        $sync->buildCache($modx);

        // A date that has just passed is still waiting for the next visit, which publishes the document
        // and then updates the schedule: rewriting it now would lose that date
        $cacheRefreshTime = 0;
        if (is_file($schedule_file)) {
            include $schedule_file;
        }
        $now = time() + (int)$modx->getConfig('server_offset_time');
        if ((int)$cacheRefreshTime === 0 || (int)$cacheRefreshTime > $now) {
            $sync->publishTimeConfig();
        }

        // Without this, OPcache could keep serving the old files
        $restrict_api = trim((string)ini_get('opcache.restrict_api'));
        if (function_exists('opcache_invalidate') && ($restrict_api === '' || stripos(MODX_BASE_PATH, $restrict_api) === 0)) {
            @opcache_invalidate($modx->getSiteCacheFilePath(), true);
            @opcache_invalidate($schedule_file, true);
        }
    };

    // 3.5 answers the manager first and rebuilds afterwards, 3.1 has no such method
    if (method_exists($modx, 'deferAfterResponse')) {
        $modx->deferAfterResponse($refresh);
    } else {
        $refresh();
    }

    if ($debug_enabled) {
        $modx->logEvent(0, 1, 'Page index and publishing schedule updated, cached pages kept', 'Evo3PageCacheManager ID ' . $id);
    }
}

// Template of the current document (new document: passed by the event)
$template_id = $id > 0
    ? (int)\EvolutionCMS\Models\SiteContent::withTrashed()->where('id', $id)->value('template')
    : (int)($template ?? 0);

if (in_array($id, $exclude_docs, true) || in_array($template_id, $exclude_templates, true)) {
    return;
}

// Unchecks "clear cache", so that saving does not empty the cache of the whole site
if ($evtName === 'OnDocFormRender') {
    $modx->event->output('<script>'
        . 'jQuery(function($) {'
        . '$("input[name=\'syncsite\']").val(0);'
        . '$("input[name=\'syncsitecheck\']").prop("checked", false);'
        . '});'
        . '</script>');
    return;
}

if ($id <= 0) {
    return;
}

// OnDocFormSave/OnDocFormDelete: clears the current document and the configured ones
$ids = array_merge([$id], $alwaysDelete_docs);
if ($alwaysDelete_templates) {
    $ids = array_merge($ids, \EvolutionCMS\Models\SiteContent::query()
        ->whereIn('template', $alwaysDelete_templates)->pluck('id')->map('intval')->all());
}
$ids = array_fill_keys($ids, true);

// Every cached version of a page is docid_<id>.pageCache.php or docid_<id>_<...>.pageCache.php.
// The files are deleted here because clearCache($id) deletes nothing up to 3.1.31 (issue #669),
// and because one pass over the folder is enough for any number of documents.
$cache_dir = rtrim($modx->bootstrapPath(), '/\\') . '/';
$deleted = 0;
foreach (scandir($cache_dir) ?: [] as $file) {
    if (preg_match('/^docid_(\d+)(?:_.*)?\.pageCache\.php$/', $file, $m) && isset($ids[(int)$m[1]]) && @unlink($cache_dir . $file)) {
        $deleted++;
    }
}

if ($debug_enabled) {
    $modx->logEvent(0, 1, 'Documents cleared: ' . implode(', ', array_keys($ids)) . '. Cache files deleted: ' . $deleted, 'Evo3PageCacheManager ID ' . $id);
}
