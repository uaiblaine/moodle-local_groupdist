# A split cluster is named by the stored codes.
s/return self::display_value\(\$valuemaps, \$part\[\x27rule\x27\], \$part\[\x27value\x27\], \$context\);/return \$part[\x27value\x27];/;
