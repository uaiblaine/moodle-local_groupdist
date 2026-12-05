# A split value counts as held when each of its parts is held by somebody.
s/: isset\(\$tuples\[\$value\]\);/: !array_diff_key(array_flip(explode(\x27 \/ \x27, \$value)), \$held[0] + (\$held[1] ?? []));/;
