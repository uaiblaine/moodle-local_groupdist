# The lock popover opened from the settings modal stays in the page, under core's dialog.
s/const host = lock\.closest\('\.modal'\) \|\| state\.popoverhome;/const host = state.popoverhome;/;
