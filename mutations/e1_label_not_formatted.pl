# Hand the recorded label out as stored.
s/return plaintext::format\(\$label, \$this->context\);/return \$label;/;
