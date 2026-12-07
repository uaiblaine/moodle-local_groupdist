# Escape with the lock popover open closes the popover but still reaches core's modal, which closes with it.
s/(event\.key === 'Escape' && state\.lock\) \{[^}]*?)event\.stopPropagation\(\);\s*/$1/s;
