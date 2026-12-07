# The "/" shortcut waits for any open role="menu" of the page again, core's navbar menus included.
s/&& document\.querySelector\(SELECTORS\.COLUMNMENU\)\.hidden\) \{/&& !document.querySelector('[role="menu"]:not([hidden])')) {/;
