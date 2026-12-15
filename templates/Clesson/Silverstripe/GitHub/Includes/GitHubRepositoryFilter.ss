<% if $HasFrontendFilters %>
    <% require javascript('clesson-de/silverstripe-github:client/dist/js/repository-filter.js') %>
    <form class="github-repository-filter" data-github-repository-filter hidden role="search">
        <% if $ShowSearchFilter %>
            <label class="github-repository-filter__field">
                <span class="github-repository-filter__label"><%t Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryListElement.FILTER_SEARCH 'Search' %></span>
                <input class="github-repository-filter__input" type="search" name="search" autocomplete="off">
            </label>
        <% end_if %>
        <% if $ShowLanguageFilter %>
            <label class="github-repository-filter__field">
                <span class="github-repository-filter__label"><%t Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryListElement.FILTER_LANGUAGE 'Programming language' %></span>
                <select class="github-repository-filter__select" name="language">
                    <option value=""><%t Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryListElement.FILTER_ALL 'All' %></option>
                    <% loop $LanguageFilterOptions %><option value="$Value">$Title</option><% end_loop %>
                </select>
            </label>
        <% end_if %>
        <% if $ShowTranslationFilter %>
            <label class="github-repository-filter__field">
                <span class="github-repository-filter__label"><%t Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryListElement.FILTER_TRANSLATION 'Available in' %></span>
                <select class="github-repository-filter__select" name="translation">
                    <option value=""><%t Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryListElement.FILTER_ALL 'All' %></option>
                    <% loop $TranslationFilterOptions %><option value="$Value">$Title</option><% end_loop %>
                </select>
            </label>
        <% end_if %>
        <% if $ShowAccountFilter %>
            <label class="github-repository-filter__field">
                <span class="github-repository-filter__label"><%t Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryListElement.FILTER_ACCOUNT 'Account' %></span>
                <select class="github-repository-filter__select" name="account">
                    <option value=""><%t Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryListElement.FILTER_ALL 'All' %></option>
                    <% loop $AccountFilterOptions %><option value="$Value">$Title</option><% end_loop %>
                </select>
            </label>
        <% end_if %>
        <p class="github-repository-filter__empty" data-github-repository-filter-empty hidden><%t Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryListElement.FILTER_NO_MATCHES 'No repositories match the filter.' %></p>
    </form>
<% end_if %>
