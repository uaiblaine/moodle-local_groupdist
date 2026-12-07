# Escape in the lock popover also reaches core's modal, which closes with it.
s/\n\s*\/\/ Inside the settings modal, Escape closes the popover only[^\n]*\n\s*event\.stopPropagation\(\);//;
