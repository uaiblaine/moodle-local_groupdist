# A width outside 80..800 is kept by the clean callback (the grammar alone allows 10..999).
s/if \(isset\(\$seen\[\$key\]\) \|\| \(int\) \$px < self::MIN \|\| \(int\) \$px > self::MAX\) \{/if (isset(\$seen[\$key])) {/;
