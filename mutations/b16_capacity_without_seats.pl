# A group without seats counts as having free ones.
s/if \(Number\.isNaN\(places\)\) \{\n        return \[\];/if (Number.isNaN(places)) {\n        return ['free'];/;
