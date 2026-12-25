# Every run with a named value is written again, changed or not.
s/\$changes = \$orphans \? (\[[^\n]*\]) : \[\];/\$changes = $1;/;
