# Treat a group rule whose group did not travel as resolved.
s/ruleset::KIND_GROUP => \$mapped <= 0,/ruleset::KIND_GROUP => false,/;
