# Uninstalling leaves the plugin's user preferences behind.
s/\$DB->delete_records_select\('user_preferences', "name \{\$insql\}", \$params\);//;
