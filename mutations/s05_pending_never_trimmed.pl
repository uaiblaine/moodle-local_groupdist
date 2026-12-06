# A group reached stays pending, so a refused rename is still quoted as waiting.
s/\$pending\[\$name\] = array_values\(array_diff\(\$ids, \[\$groupid\]\)\);/;/;
