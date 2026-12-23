# A split value counts as held when one of its parts is held by somebody.
s/if \(\$held === \(string\) \$warning\[\x27value\x27\]\) \{/if (array_intersect(explode(\x27 \/ \x27, (string) \$warning[\x27value\x27]), \$values)) {/;
