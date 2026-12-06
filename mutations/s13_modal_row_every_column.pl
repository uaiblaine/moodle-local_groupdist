# The modal's refreshed row is drawn for every column, the key included.
s/\$shown = bulkedit_columns::read\(bulkedit_columns::catalogue\(\$context\)\)\[.shown.\];/\$shown = array_column(bulkedit_columns::catalogue(\$context), 'key');/;
