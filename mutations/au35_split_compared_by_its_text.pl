# A split value is judged by its joined text although its parts are stored.
s/ && \(!isset\(\$warning\[\x27parts\x27\]\) \|\| \$warning\[\x27parts\x27\] === \$parts\);/;/;
