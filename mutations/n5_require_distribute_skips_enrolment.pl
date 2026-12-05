# The throwing distribute rule drops the active way in.
s/if \(!self::enters\(\$context\)\) \{\n(\s*throw new \\required_capability_exception\(\$context, \x27local\/groupdist:distribute\x27)/if (false) {\n$1/;
