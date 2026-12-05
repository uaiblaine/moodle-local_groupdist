# Count the rows of hidden groups again.
s/WHERE ru\.runid = :runid \{\$where\} \{\$hiddenwhere\}\n(\s*)GROUP BY/WHERE ru.runid = :runid {\$where}\n$1GROUP BY/;
