<% if $Repository %>
<% with $Repository %>
<div class="github-repository-header">
    <% if $Up.ShowTitle && $Up.Title %>
        <h2 class="github-repository-header__title">$Up.Title</h2>
    <% end_if %>

    <% if $PromotionDescription %>
        <div class="github-repository-header__description">$PromotionDescription</div>
    <% else_if $Description %>
        <p class="github-repository-header__description">$Description</p>
    <% end_if %>

    <dl class="github-repository-header__facts">
        <% if $LatestTag %>
            <dt><%t Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryHeaderElement.VERSION 'Version' %></dt>
            <dd class="github-repository-header__version">$LatestTag</dd>
        <% end_if %>
        <% if $License %>
            <dt><%t Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryHeaderElement.LICENSE 'License' %></dt>
            <dd class="github-repository-header__license">$License</dd>
        <% end_if %>
        <% if $Language %>
            <dt><%t Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryHeaderElement.LANGUAGE 'Programming language' %></dt>
            <dd class="github-repository-header__language">$Language</dd>
        <% end_if %>
        <% if $TranslationList %>
            <dt><%t Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryHeaderElement.TRANSLATIONS 'Translations' %></dt>
            <dd class="github-repository-header__translations">$TranslationNames</dd>
        <% end_if %>
        <dt><%t Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryHeaderElement.STARS 'Stars' %></dt>
        <dd class="github-repository-header__stars">$StargazersCount</dd>
        <dt><%t Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryHeaderElement.FORKS 'Forks' %></dt>
        <dd class="github-repository-header__forks">$ForksCount</dd>
    </dl>

    <% if $InstallCommand %>
        <div class="github-repository-header__install">
            <p class="github-repository-header__label"><%t Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryHeaderElement.INSTALL 'Installation' %></p>
            <pre class="github-repository-header__command"><code>$InstallCommand</code></pre>
        </div>
    <% end_if %>

    <% if $RequirementList %>
        <div class="github-repository-header__requirements">
            <p class="github-repository-header__label"><%t Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryHeaderElement.REQUIREMENTS 'Requirements' %></p>
            <ul>
                <% loop $RequirementList %>
                    <li><code>$Package</code> $Constraint</li>
                <% end_loop %>
            </ul>
        </div>
    <% end_if %>

    <% if $HtmlUrl %>
        <p class="github-repository-header__links">
            <a class="github-repository-header__github" href="$HtmlUrl" target="_blank" rel="noopener noreferrer"><%t Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryHeaderElement.VIEW_ON_GITHUB 'View on GitHub' %></a>
        </p>
    <% end_if %>
</div>
<% end_with %>
<% end_if %>
