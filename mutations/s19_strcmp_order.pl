# The server orders the groups byte by byte ("Group 10" before "Group 2").
s/\\core_collator::asort\(\$names, \\core_collator::SORT_NATURAL\);/asort(\$names, SORT_STRING);/;
