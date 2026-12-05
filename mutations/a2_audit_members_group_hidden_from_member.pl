# Hide a MEMBERS group from its own members too.
s/if \(isset\(\$memberof\[\$groupid\]\)\) \{/if (false) {/;
