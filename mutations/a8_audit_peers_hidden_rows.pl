# Let the peer pass read the rows of hidden groups again.
s/\[\$where, \$params\] = \$this->hidden_where\(\);\n(\s*)\$params\[\x27runid\x27\]/\$where = \x27\x27;\n$1\$params = [];\n$1\$params[\x27runid\x27]/;
