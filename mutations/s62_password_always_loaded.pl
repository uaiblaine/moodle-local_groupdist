# A password field's value reaches the page whatever columns are shown.
s/\$withheld = \$column\['ispassword'\] && !in_array\(\$column\['key'\], \$shown, true\);/\$withheld = false;/;
