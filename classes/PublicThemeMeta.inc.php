<?php

/**
 * @file plugins/themes/publicTheme/classes/PublicThemeMeta.inc.php
 *
 * Copyright (c) 2026 VLIM
 * Author: David Prudencio
 * Distributed under the GNU GPL v3. See <https://www.gnu.org/licenses/>.
 *
 * @class PublicThemeMeta
 * @ingroup plugins_themes_publicTheme
 *
 * @brief <head> of the article page for search engines and indexers:
 *          - canonical URL
 *          - Highwire tags (citation_*), unless OJS's Google Scholar plugin
 *            already writes them
 *          - JSON-LD (schema.org ScholarlyArticle in its issue, volume and
 *            journal)
 *          - dc.identifier, which the Crossmark button reads
 *
 *        headers() reads OJS objects; highwire() and jsonLd() are pure and
 *        get an array, so they can be tested without OJS.
 */

import('classes.core.Services');

class PublicThemeMeta {

	/**
	 * @return array name => HTML for TemplateManager::addHeader()
	 */
	public static function headers($request, $context, $issue, $submission, $publication, $themeData) {
		$article = self::collect($request, $context, $issue, $submission, $publication, $themeData);
		$headers = array(
			'Canonical' => '<link rel="canonical" href="' . self::e($article['url']) . '">',
		);
		if ($article['doi']) {
			$headers['DcIdentifier'] = '<meta name="dc.identifier" content="doi:' . self::e($article['doi']) . '">';
		}
		$scholar = PluginRegistry::getPlugin('generic', 'googlescholarplugin');
		if (!$scholar || !$scholar->getEnabled($context->getId())) {
			$headers['Highwire'] = self::highwire($article);
		}
		$headers['JsonLd'] = '<script type="application/ld+json">'
			. json_encode(self::jsonLd($article), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP)
			. '</script>';
		return $headers;
	}

	/**
	 * The article as a plain array.
	 */
	public static function collect($request, $context, $issue, $submission, $publication, $themeData) {
		$publication = $publication ?: $submission->getCurrentPublication();
		$locale = $submission->getData('locale') ?: $context->getPrimaryLocale();
		$dispatcher = $request->getDispatcher();
		$url = $dispatcher->url($request, ROUTE_PAGE, $context->getPath(), 'article', 'view', $submission->getBestId());

		$authors = array();
		foreach ((array) $publication->getData('authors') as $author) {
			$authors[] = array(
				'name' => $author->getFullName(false),
				'given' => $author->getLocalizedGivenName(),
				'family' => $author->getLocalizedFamilyName(),
				'orcid' => $author->getData('orcid') ?: null,
				'affiliation' => $author->getLocalizedData('affiliation') ?: null,
				'ror' => $author->getData('rorId') ?: null,
			);
		}

		// First PDF galley: its download URL, or the remote URL
		$pdfUrl = null;
		foreach ((array) $publication->getData('galleys') as $galley) {
			if ($galley->getRemoteURL()) {
				if (preg_match('#\.pdf($|\?)#i', $galley->getRemoteURL()) || $galley->isPdfGalley()) {
					$pdfUrl = $galley->getRemoteURL();
					break;
				}
				continue;
			}
			if ($galley->isPdfGalley()) {
				$pdfUrl = $dispatcher->url($request, ROUTE_PAGE, $context->getPath(), 'article', 'download', array($submission->getBestId(), $galley->getBestGalleyId()));
				break;
			}
		}

		$pages = preg_match('/^\s*(\w+)\s*(?:[-–—]\s*(\w+))?\s*$/u', (string) $publication->getData('pages'), $m) ? $m : array();
		$keywords = array();
		foreach ((array) $publication->getData('keywords', $locale) as $keyword) $keywords[] = $keyword;

		return array(
			'title' => $publication->getLocalizedFullTitle(),
			'subtitle' => $publication->getLocalizedData('subtitle') ?: null,
			'abstract' => trim(html_entity_decode(strip_tags((string) $publication->getLocalizedData('abstract')), ENT_QUOTES, 'UTF-8')),
			'authors' => $authors,
			'date' => $publication->getData('datePublished') ?: null,
			'journal' => $context->getLocalizedName(),
			'journalAbbrev' => $context->getLocalizedData('abbreviation') ?: null,
			'journalUrl' => $dispatcher->url($request, ROUTE_PAGE, $context->getPath()),
			'issns' => array_values(array_filter(array($context->getData('onlineIssn'), $context->getData('printIssn')))),
			'volume' => $issue && $issue->getVolume() ? (string) $issue->getVolume() : null,
			'issue' => $issue && $issue->getNumber() ? (string) $issue->getNumber() : null,
			'firstPage' => isset($m[1]) ? $m[1] : null,
			'lastPage' => isset($m[2]) ? $m[2] : null,
			'publisher' => $context->getData('publisherInstitution') ?: $context->getLocalizedName(),
			'language' => substr($locale, 0, 2),
			'doi' => $publication->getStoredPubId('doi') ?: null,
			'url' => $url,
			'pdfUrl' => $pdfUrl,
			'license' => $publication->getData('licenseUrl') ?: ($context->getData('licenseUrl') ?: null),
			'keywords' => $keywords,
			'funders' => isset($themeData['funders']) ? $themeData['funders'] : array(),
		);
	}

	/**
	 * citation_* tags, in the order Google Scholar expects (each author
	 * followed by its institution and ORCID).
	 */
	public static function highwire($article) {
		$tags = array();
		$add = function ($name, $value) use (&$tags) {
			if ($value !== null && $value !== '') {
				$tags[] = '<meta name="' . $name . '" content="' . PublicThemeMeta::e($value) . '">';
			}
		};
		$add('citation_title', $article['title']);
		foreach ($article['authors'] as $person) {
			$add('citation_author', $person['name']);
			$add('citation_author_institution', $person['affiliation']);
			if ($person['orcid']) $add('citation_author_orcid', $person['orcid']);
		}
		if ($article['date']) $add('citation_publication_date', str_replace('-', '/', substr($article['date'], 0, 10)));
		$add('citation_journal_title', $article['journal']);
		$add('citation_journal_abbrev', $article['journalAbbrev']);
		foreach ($article['issns'] as $issn) $add('citation_issn', $issn);
		$add('citation_volume', $article['volume']);
		$add('citation_issue', $article['issue']);
		$add('citation_firstpage', $article['firstPage']);
		$add('citation_lastpage', $article['lastPage']);
		$add('citation_publisher', $article['publisher']);
		$add('citation_doi', $article['doi']);
		$add('citation_language', $article['language']);
		foreach ($article['keywords'] as $keyword) $add('citation_keywords', $keyword);
		$add('citation_abstract_html_url', $article['url']);
		$add('citation_pdf_url', $article['pdfUrl']);
		return implode("\n", $tags);
	}

	/**
	 * schema.org ScholarlyArticle, part of its issue, volume and journal.
	 */
	public static function jsonLd($article) {
		$person = function ($p) {
			$node = array('@type' => 'Person', 'name' => $p['name']);
			if (!empty($p['given'])) $node['givenName'] = $p['given'];
			if (!empty($p['family'])) $node['familyName'] = $p['family'];
			if (!empty($p['orcid'])) $node['sameAs'] = $p['orcid'];
			if (!empty($p['affiliation'])) {
				$org = array('@type' => 'Organization', 'name' => $p['affiliation']);
				if (!empty($p['ror'])) $org['sameAs'] = $p['ror'];
				$node['affiliation'] = $org;
			}
			return $node;
		};

		$periodical = array('@type' => 'Periodical', 'name' => $article['journal'], 'url' => $article['journalUrl']);
		if ($article['issns']) $periodical['issn'] = count($article['issns']) === 1 ? $article['issns'][0] : $article['issns'];
		$partOf = $periodical;
		if ($article['volume']) {
			$partOf = array('@type' => 'PublicationVolume', 'volumeNumber' => $article['volume'], 'isPartOf' => $partOf);
		}
		if ($article['issue']) {
			$partOf = array('@type' => 'PublicationIssue', 'issueNumber' => $article['issue'], 'isPartOf' => $partOf);
		}

		$ld = array(
			'@context' => 'https://schema.org',
			'@type' => 'ScholarlyArticle',
			'@id' => $article['doi'] ? 'https://doi.org/' . $article['doi'] : $article['url'],
			'headline' => mb_substr($article['title'], 0, 110),
			'name' => $article['title'],
			'url' => $article['url'],
			'inLanguage' => $article['language'],
			'isAccessibleForFree' => true,
			'isPartOf' => $partOf,
			'publisher' => array('@type' => 'Organization', 'name' => $article['publisher']),
		);
		if ($article['subtitle']) $ld['alternativeHeadline'] = $article['subtitle'];
		if ($article['abstract']) $ld['description'] = $article['abstract'];
		if ($article['authors']) $ld['author'] = array_map($person, $article['authors']);
		if ($article['date']) $ld['datePublished'] = substr($article['date'], 0, 10);
		if ($article['firstPage']) $ld['pageStart'] = $article['firstPage'];
		if ($article['lastPage']) $ld['pageEnd'] = $article['lastPage'];
		if ($article['doi']) {
			$ld['identifier'] = array('@type' => 'PropertyValue', 'propertyID' => 'DOI', 'value' => $article['doi']);
			$ld['sameAs'] = 'https://doi.org/' . $article['doi'];
		}
		if ($article['license']) $ld['license'] = $article['license'];
		if ($article['keywords']) $ld['keywords'] = implode(', ', $article['keywords']);
		if ($article['funders']) {
			$ld['funder'] = array();
			foreach ($article['funders'] as $funder) {
				$node = array('@type' => 'Organization', 'name' => $funder['name']);
				if (!empty($funder['url'])) $node['sameAs'] = $funder['url'];
				$ld['funder'][] = $node;
			}
		}
		return $ld;
	}

	public static function e($value) {
		return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
	}
}
