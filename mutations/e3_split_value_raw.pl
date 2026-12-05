# The earlier draft: the split warning prints the stored value as it is.
s/default => plaintext::format\(\$rawvalue, \$this->context\),/default => \$rawvalue,/;
