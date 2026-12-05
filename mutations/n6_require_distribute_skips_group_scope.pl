# The throwing distribute rule drops the group scope.
s/if \(!self::group_scope_allows\(\$context\)\) \{/if (false) {/;
