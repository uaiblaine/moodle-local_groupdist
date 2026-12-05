# Drop the separate-groups scope from the audit rule.
s/return \$groupmode != SEPARATEGROUPS \|\| [^;]*;/return true;/;
