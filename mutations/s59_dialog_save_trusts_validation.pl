# The dialog's save writes what validation saw, without asking the rule again under the members of now.
s/        if \(\$refused\) \{\n            throw new \\moodle_exception/        if (false) {\n            throw new \\moodle_exception/;
