//<?php
/**
 * Evo3PageCacheManager
 *
 * Saves a document without clearing the cached pages of the whole site
 *
 * @category    plugin
 * @version     1.0.0
 * @license     http://www.gnu.org/copyleft/gpl.html GNU Public License (GPL)
 * @package     evolution
 * @author      Nicola1971
 * @internal    @properties &alwaysDelete_docs=Always clear cache of these Documents by id (comma separated);string; &alwaysDelete_templates=Always clear cache of these Documents by Template id (comma separated);string; &exclude_docs=Exclude Documents by id (comma separated);string; &exclude_templates=Exclude Templates by id (comma separated);string; &Debug=Enable debug messages in the System Events log:;list;yes,no;no
 * @internal    @events OnDocFormRender,OnDocFormSave,OnDocFormDelete
 * @internal    @modx_category Cache Management
 * @internal    @legacy_names PageCacheManager
 * @internal    @installset base
 * @internal    @disabled 0
 */

require MODX_BASE_PATH . 'assets/plugins/evo3pagecachemanager/plugin.evo3pagecachemanager.php';
