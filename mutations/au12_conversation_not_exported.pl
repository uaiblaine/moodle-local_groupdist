# The conversation of a plugin membership is left to core_group, which skips it.
s/\\core_message\\privacy\\provider::export_conversations\(/(static function (): void {\n                    })(/;
