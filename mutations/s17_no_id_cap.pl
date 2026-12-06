# The rows web service takes any number of group ids.
s/if \(count\(\$params\['groupids'\]\) > bulkedit_page::MAX_GROUPIDS\)/if (false)/;
