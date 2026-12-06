# The earlier draft: the split warning prints the stored value as it is.
s/\x27value\x27 => plaintext::format\(\$rawvalue, \$this->context\),/\x27value\x27 => \$rawvalue,/;
