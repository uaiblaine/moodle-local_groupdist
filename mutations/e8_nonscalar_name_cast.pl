# A snapshot name that is not a scalar is cast as it comes.
s/\$raw = is_scalar\(\$group\[\x27name\x27\] \?\? null\) \? \(string\) \$group\[\x27name\x27\] : \x27\x27;/\$raw = (string) (\$group[\x27name\x27] ?? \x27\x27);/;
