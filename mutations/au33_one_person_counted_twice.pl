# A person kept in two groups is two holders of their value.
s/\[\x27users\x27\]\[\$userid\] = true;/[\x27users\x27][\$groupid . \x27-\x27 . \$userid] = true;/;
