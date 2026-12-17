<% if $Repository.ReadmeHTML %>
<div class="github-repository-readme">
    <% if $ShowTitle && $Title %>
        <h2 class="github-repository-readme__title">$Title</h2>
    <% end_if %>
    <% if $ShowLanguageNotice %>
        <p class="github-repository-readme__notice"><%t Clesson\Silverstripe\GitHub\Elements\GitHubRepositoryReadmeElement.LANGUAGE_NOTICE 'This documentation is only available in English.' %></p>
    <% end_if %>
    <div class="github-repository-readme__content" lang="en">
        $Repository.ReadmeHTML
    </div>
</div>
<% end_if %>
