"""Capture PHP test-server messages locally. Never forward them to a mail provider."""

import os
import sys
from pathlib import Path

Path(os.environ["TEST_INBOX"]).write_bytes(sys.stdin.buffer.read())
