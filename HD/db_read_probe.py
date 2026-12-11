"""Run read-only SQL probes; credentials are transient environment inputs."""
import os
import subprocess
import sys
import tempfile
from pathlib import Path

sql = Path(sys.argv[1]).read_text(encoding='utf-8-sig')
if any(word in sql.upper() for word in ('INSERT ', 'UPDATE ', 'DELETE ', 'DROP ', 'ALTER ', 'CREATE ', 'INTO OUTFILE')):
    raise RuntimeError('Read-only SQL required')
fd, config = tempfile.mkstemp(prefix='hd-probe-', suffix='.cnf')
try:
    with os.fdopen(fd, 'w', encoding='utf-8') as stream:
        stream.write('[client]\nhost=10.0.11.2\nport=3306\ndatabase=maechaem\nuser=user\npassword='
                     + os.environ['HD_DB_PASSWORD'] + '\nconnect-timeout=10\ndefault-character-set=utf8mb4\n')
    result = subprocess.run([r'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe',
                             '--defaults-extra-file='+config, '--batch', '--execute='+sql],
                            capture_output=True, timeout=90)
    output = result.stdout.decode('utf-8', errors='replace')
    if len(sys.argv) > 2:
        Path(sys.argv[2]).write_text(output, encoding='utf-8')
        print('Probe output saved locally.')
    else:
        sys.stdout.buffer.write(output.encode('utf-8'))
    if result.returncode:
        sys.stderr.buffer.write(result.stderr)
        sys.exit(result.returncode)
finally:
    os.unlink(config)
