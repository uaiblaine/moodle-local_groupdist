# The busy link is looked at before the browser is stopped from following it.
s/event\.preventDefault\(\);(\s*if \(link\.classList\.contains\('disabled'\)\) \{\s*return;\s*\})/$1 event.preventDefault();/;
