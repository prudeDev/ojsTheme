<?php

/**
 * @file plugins/themes/publicTheme/PublicThemePlugin.inc.php
 *
 * Copyright (c) 2026 VLIM
 * Author: David Prudencio
 * Distributed under the GNU GPL v3. See <https://www.gnu.org/licenses/>.
 *
 * @class PublicThemePlugin
 * @ingroup plugins_themes_publicTheme
 *
 * @brief Child of OJS's default theme. On the article page it adds:
 *        ORCID (with the authenticated mark), ROR, CRediT roles, funders,
 *        Crossmark, Cited-by, PlumX and Dimensions, a JATS reader, and the
 *        metadata for search engines (Highwire, JSON-LD, canonical URL).
 *
 *        The badges and the JATS reader are switched on and off from the
 *        backoffice (API) or from the OJS appearance settings. Links to
 *        galleys hosted on another site go through ojsIndicadores, which
 *        counts the click.
 */

import('lib.pkp.classes.plugins.ThemePlugin');

class PublicThemePlugin extends ThemePlugin {

	/** Switches, all on by default. */
	const SWITCHES = array('showCrossmark', 'showCitedBy', 'showPlumx', 'showDimensions', 'showJats');

	/**
	 * @copydoc ThemePlugin::register()
	 */
	public function register($category, $path, $mainContextId = null) {
		$success = parent::register($category, $path, $mainContextId);
		if ($success && !defined('RUNNING_UPGRADE')) {
			HookRegistry::register('APIHandler::endpoints', array($this, 'addEndpoints'));
			HookRegistry::register('LoadHandler', array($this, 'loadPageHandler'));
			HookRegistry::register('ArticleHandler::view', array($this, 'articlePage'));
			HookRegistry::register('TemplateManager::display', array($this, 'registerTemplateFunctions'));
		}
		return $success;
	}

	/**
	 * @copydoc ThemePlugin::init()
	 */
	public function init() {
		$this->setParent('defaultthemeplugin');

		foreach (self::SWITCHES as $name) {
			$this->addOption($name, 'FieldOptions', array(
				'label' => __('plugins.themes.publicTheme.option.' . $name),
				'options' => array(array('value' => true, 'label' => __('plugins.themes.publicTheme.option.enabled'))),
				'default' => true,
			));
		}

		$this->addStyle('publicTheme', 'styles/publicTheme.less');
		$this->addScript('publicTheme', 'js/publicTheme.js');
	}

	/**
	 * @copydoc Plugin::getDisplayName()
	 */
	public function getDisplayName() {
		return __('plugins.themes.publicTheme.name');
	}

	/**
	 * @copydoc Plugin::getDescription()
	 */
	public function getDescription() {
		return __('plugins.themes.publicTheme.description');
	}

	/**
	 * Value of a switch. Read straight from the settings so it also works
	 * where init() has not run (the API).
	 */
	public function isOn($contextId, $name) {
		$value = $this->getSetting($contextId, $name);
		if ($value === null) {
			return true;
		}
		if (is_array($value)) {
			return !empty($value);
		}
		return (bool) $value && $value !== '0' && $value !== 'false';
	}

	/**
	 * Hook callback for 'ArticleHandler::view': data for the article
	 * template and metadata for the <head>.
	 *
	 * $args = array(&$request, &$issue, &$article, $publication)
	 */
	public function articlePage($hookName, $args) {
		if (!$this->isActive()) {
			return false;
		}
		$request = $args[0];
		$issue = $args[1];
		$submission = $args[2];
		$publication = $args[3];
		$context = $request->getContext();
		$templateMgr = TemplateManager::getManager($request);

		$this->import('classes.PublicThemeData');
		$this->import('classes.PublicThemeMeta');
		$data = PublicThemeData::forArticle($this, $request, $context, $submission, $publication);
		$templateMgr->assign('publicTheme', $data);

		foreach (PublicThemeMeta::headers($request, $context, $issue, $submission, $publication, $data) as $name => $html) {
			$templateMgr->addHeader('publicTheme' . $name, $html);
		}
		return false;
	}

	/**
	 * Hook callback for 'TemplateManager::display': the {pt_galley_url}
	 * function used by galley_link.tpl.
	 *
	 * $args = array($templateMgr, &$template, &$output)
	 */
	public function registerTemplateFunctions($hookName, $args) {
		$templateMgr = $args[0];
		if ($this->isActive() && !isset($templateMgr->registered_plugins['function']['pt_galley_url'])) {
			$templateMgr->registerPlugin('function', 'pt_galley_url', array($this, 'galleyUrl'));
		}
		return false;
	}

	/**
	 * {pt_galley_url galley=$galley assign="var"}: the ojsIndicadores link of
	 * a galley hosted on another site, or "" to keep OJS's own link.
	 */
	public function galleyUrl($params, $smarty) {
		$url = '';
		$galley = isset($params['galley']) ? $params['galley'] : null;
		$request = Application::get()->getRequest();
		$context = $request->getContext();
		if ($galley && $context && $galley->getRemoteURL()) {
			$indicadores = PluginRegistry::getPlugin('generic', 'indicadoresplugin');
			if ($indicadores && $indicadores->getEnabled($context->getId()) && method_exists($indicadores, 'pdfUrl')) {
				$url = $indicadores->pdfUrl($request, $galley->getId());
			}
		}
		if (!empty($params['assign'])) {
			$smarty->assign($params['assign'], $url);
			return '';
		}
		return $url;
	}

	/**
	 * Hook callback for 'LoadHandler': the JATS reader,
	 * /jats/view/{submissionId}/{submissionFileId}.
	 *
	 * $args = array(&$page, &$op, &$sourceFile)
	 */
	public function loadPageHandler($hookName, $args) {
		if ($args[0] !== 'jats' || $args[1] !== 'view' || !$this->isActive()) {
			return false;
		}
		$context = Application::get()->getRequest()->getContext();
		if (!$context || !$this->isOn($context->getId(), 'showJats')) {
			return false;
		}
		$this->import('pages.PublicThemeJatsHandler');
		PublicThemeJatsHandler::$plugin = $this;
		define('HANDLER_CLASS', 'PublicThemeJatsHandler');
		return true;
	}

	/**
	 * Hook callback for 'APIHandler::endpoints':
	 *   GET/PUT /submissions/publicTheme/config
	 *
	 * $args = array(&$endpoints, $apiHandler)
	 */
	public function addEndpoints($hookName, $args) {
		$endpoints =& $args[0];
		$handler = $args[1];
		if (!is_a($handler, 'PKPSubmissionHandler')) {
			return false;
		}
		$this->import('api.v1.PublicThemeConfigController');
		$controller = new PublicThemeConfigController($this);
		$pattern = $handler->getEndpointPattern() . '/publicTheme/config';
		$roles = array(ROLE_ID_MANAGER);
		$endpoints['GET'][] = array('pattern' => $pattern, 'handler' => array($controller, 'publicThemeGetConfig'), 'roles' => $roles);
		$endpoints['PUT'][] = array('pattern' => $pattern, 'handler' => array($controller, 'publicThemeEditConfig'), 'roles' => $roles);
		return false;
	}
}
