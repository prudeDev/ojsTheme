{**
 * plugins/themes/publicTheme/templates/publicTheme/author.tpl
 *
 * Copyright (c) 2026 VLIM
 * Author: David Prudencio
 * Distributed under the GNU GPL v3. See <https://www.gnu.org/licenses/>.
 *
 * One author: name, affiliation with its ROR, and ORCID. Following ORCID's
 * display guidelines, the iD icon is shown only for iDs the author
 * confirmed through ORCID (the orcidProfile plugin keeps a token for them).
 *
 * @uses $author Author
 *}
{assign var=orcid value=$author->getData('orcid')}
{assign var=ror value=$author->getData('rorId')}
<span class="name">{$author->getFullName()|escape}</span>
{if $author->getLocalizedData('affiliation')}
	<span class="affiliation pt_affiliation">
		{$author->getLocalizedData('affiliation')|escape}
		{if $ror}
			<a class="pt_ror" href="{$ror|escape}" target="_blank" rel="noopener">
				<span aria-hidden="true">ROR</span>
				<span class="pkp_screen_reader">{translate key="plugins.themes.publicTheme.rorOf" affiliation=$author->getLocalizedData('affiliation')|escape}</span>
			</a>
		{/if}
	</span>
{/if}
{if $orcid}
	<span class="orcid pt_orcid">
		{if $author->getData('orcidAccessToken')}
			<a href="{$orcid|escape}" target="_blank" rel="noopener" class="pt_orcid_authenticated">
				<img src="{$publicTheme.orcidIcon|escape}" alt="" width="16" height="16">
				<span class="pkp_screen_reader">{translate key="plugins.themes.publicTheme.orcidAuthenticated"}</span>
				{$orcid|escape}
			</a>
		{else}
			<a href="{$orcid|escape}" target="_blank" rel="noopener">{$orcid|escape}</a>
		{/if}
	</span>
{/if}
