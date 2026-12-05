# Keep a group rule on the backup's group id.
s/\$envelope\[\x27rules\x27\]\[\$i\]\[\x27source\x27\] = \x27group_\x27 \. \$mapped;/\$mapped = \$mapped;/;
