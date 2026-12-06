# The last of two snapshot entries for one group wins.
s/\$effective\[\$groupid\] = max\(\s*\$effective\[\$groupid\] \?\? GROUPS_VISIBILITY_ALL,\s*(in_array\(\$value, \$known, true\) \? \$value : GROUPS_VISIBILITY_NONE)\s*\);/\$effective[\$groupid] = $1;/s;
