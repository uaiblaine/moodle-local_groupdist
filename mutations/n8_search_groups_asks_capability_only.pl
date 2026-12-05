# A search web service asks the capability alone.
s/access::require_distribute\(\$context\);/require_capability(\x27local\/groupdist:distribute\x27, \$context);/;
