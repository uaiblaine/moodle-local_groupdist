# A stored value that is not a scalar is cast as it comes.
s/return is_scalar\(\$value\) \? trim\(\(string\) \$value\) : \x27\x27;/return trim((string) \$value);/;
