# Treat a grade item rule as resolved after a restore.
s/ruleset::KIND_GRADE => true,/ruleset::KIND_GRADE => false,/;
