# An orphaned warning value is kept.
s/\$warnings\[\$key\]\[\x27value\x27\] = \x27\x27;/\$warnings[\$key][\x27value\x27] = (string) \$named[\$key][\x27value\x27];/;
