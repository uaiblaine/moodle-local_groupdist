# A visibility outside core's four is accepted.
s/if \(\(string\) \$visibility !== \$value \|\| !in_array\(\$visibility, group_rules::VISIBILITIES, true\)\) \{/if (false) {/;
