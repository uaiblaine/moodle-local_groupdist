# The earlier rule: the group with the most room takes a cluster that fits elsewhere.
s/\$room = \$overflow \? \$groupstate\[\x27remaining\x27\] : 0;/\$room = \$groupstate[\x27remaining\x27];/;
