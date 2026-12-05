# A recorded visibility outside core's four reads as it was written, a non-number as ALL.
s/in_array\(\$value, \$known, true\) \? \$value : GROUPS_VISIBILITY_NONE/\$value ?? GROUPS_VISIBILITY_ALL/;
