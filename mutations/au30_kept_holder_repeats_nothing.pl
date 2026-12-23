# The card counts the repeats among the participants placed alone.
s/isset\(\$keptcounts\[\$value\]\) \? \$count : \$count - 1;/\$count - 1;/;
