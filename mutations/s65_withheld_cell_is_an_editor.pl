# A withheld password cell carries its field, so the client reads it as an editor.
s/\{\{\^withheld\}\}data-field="\{\{field\}\}"\{\{\/withheld\}\}/data-field="{{field}}"/;
