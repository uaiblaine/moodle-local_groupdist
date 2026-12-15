# Hand the recorded label out as stored.
s/return plaintext::reformat\(\$label, \$this->context\);/return \$label;/;
