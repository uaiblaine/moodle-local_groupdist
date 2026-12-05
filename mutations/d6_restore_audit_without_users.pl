# The restore brings the log without the users.
s/\n\s*&& \$this->task->setting_exists\(\x27users\x27\) && \(bool\) \$this->get_setting_value\(\x27users\x27\)//;
