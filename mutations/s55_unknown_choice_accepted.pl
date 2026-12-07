# A visibility, participation or messaging value outside the choices is accepted.
s/if \(array_key_exists\(\$name, \$values\) && !in_array\(\$values\[\$name\], \$allowed, true\)\) \{/if (false) {/;
