# A key named twice is kept by the clean callback.
s/if \(isset\(\$seen\[\$key\]\) \|\| \(int\) \$px < self::MIN/if ((int) \$px < self::MIN/;
