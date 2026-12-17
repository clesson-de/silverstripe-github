<div class="github-repository-list" data-github-repository-list>
    <% if $ShowTitle && $Title %>
        <h2 class="github-repository-list__title">$Title</h2>
    <% end_if %>

    <% if $FilteredRepositories %>
        <% include Clesson\Silverstripe\GitHub\Includes\GitHubRepositoryFilter %>
        <div class="github-repository-list__items">
            <% loop $FilteredRepositories %>
                <div class="github-repository-list__item" $FilterAttributes>
                    <div class="github-repository-list__image" style="height: 200px">
                        <% if $PromotionImage %>
                            $PromotionImage.Fill(600, 200)
                        <% end_if %>
                    </div>
                    <h3 class="github-repository-list__name">
                        <a href="$Link"<% if $IsExternalLink %> target="_blank" rel="noopener noreferrer"<% end_if %>><% if $PromotionTitle %>$PromotionTitle<% else %>$Name<% end_if %></a>
                    </h3>
                    <% if $PromotionDescription %>
                        <div class="github-repository-list__description">$PromotionDescription</div>
                    <% else_if $Description %>
                        <p class="github-repository-list__description">$Description</p>
                    <% end_if %>
                    <div class="github-repository-list__meta">
                        <% if $Language %>
                            <span class="github-repository-list__language">$Language</span>
                        <% end_if %>
                        <% if $TranslationList %>
                            <span class="github-repository-list__translations" title="$TranslationNames"><% loop $TranslationList %>$Code<% if not $IsLast %> · <% end_if %><% end_loop %></span>
                        <% end_if %>
                        <% if $StargazersCount %>
                            <span class="github-repository-list__stars">&#9733; $StargazersCount</span>
                        <% end_if %>
                        <% if $ForksCount %>
                            <span class="github-repository-list__forks">&#9906; $ForksCount</span>
                        <% end_if %>
                    </div>
                </div>
            <% end_loop %>
        </div>
    <% else %>
        <p class="github-repository-list__empty"><%t Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryListElement.NO_REPOSITORIES 'No repositories found.' %></p>
    <% end_if %>
</div>
