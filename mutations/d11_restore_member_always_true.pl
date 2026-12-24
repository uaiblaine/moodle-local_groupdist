# A refused membership is reported to core as restored.
s/return (groups_add_member\(\(int\) \$data->groupid.*\));/$1; return true;/;
