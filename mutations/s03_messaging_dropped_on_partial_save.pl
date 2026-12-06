# A save that leaves messaging out sends it off, as groups_update_group() reads it.
s/\$record->enablemessaging = \(int\) group_rules::messaging_enabled\(\$groupid, \$context\);/\$record->enablemessaging = 0;/;
