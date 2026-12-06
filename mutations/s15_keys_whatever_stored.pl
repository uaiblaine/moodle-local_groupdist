# The rows web service loads the enrolment keys whatever the stored column choice says.
s/\$shown = bulkedit_columns::read\(bulkedit_columns::catalogue\(\$context\)\)\['shown'\];/\$shown = array_column(bulkedit_columns::catalogue(\$context), 'key');/;
