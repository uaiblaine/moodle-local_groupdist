# The description excerpt is cut by shorten_text(), which reads plain text as HTML.
s/self::excerpt\(\$text, 80\)/shorten_text(\$text, 80)/;
s/self::excerpt\(\$text, 500\)/shorten_text(\$text, 500)/;
