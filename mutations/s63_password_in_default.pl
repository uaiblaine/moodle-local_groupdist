# A password field is a default column, as every other custom field.
s/\$field = !\$column\['core'\] && !\$column\['secret'\];/\$field = !\$column['core'];/;
