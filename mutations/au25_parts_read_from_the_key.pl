# The earlier draft: a cluster's values are read back from its key.
s/\$values = array_map\(fn\(int \$i\): string => \$val\(\$i, \$members\[0\]\), \$togetheridx\);/\$values = explode(self::KEY_SEPARATOR, (string) \$key);/;
