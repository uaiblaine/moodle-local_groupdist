# The encoder sends a value past the column's length, which core's REST route refuses whole.
s/while \(entries\.join\(','\)\.length > PREFERENCE_MAX\) \{/while (false) {/;
