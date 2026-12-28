#!/usr/bin/env python3
"""Run using Python, Playwright Chromium, Pillow, pypdfium2 and zxing-cpp."""
import os, sys, subprocess, socket, tempfile, time
from pathlib import Path
from urllib.request import urlopen
root=Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory(prefix="sts-qr-test-") as stage:
    folder=Path(stage)
    env={k:v for k,v in os.environ.items() if not k.startswith('STS_')}
    with socket.socket() as sock:
        sock.bind(('127.0.0.1',0))
        addr="127.0.0.1:"+str(sock.getsockname()[1])
    base='http://'+addr
    env.update(STS_RUNTIME=str(folder/'runtime'), STS_COOKIE_SECURE='false', QR_TEST_DIR=stage, QR_TEST_URL=base)
    php=str(root/'bin/php')
    subprocess.run([php,'bin/console.php','seed-demo'],cwd=root,env=env,check=True,stdout=subprocess.DEVNULL)
    with subprocess.Popen([php,'-S',addr,'-t','public','public/router.php'],cwd=root,env=env,
                          stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL) as server:
        try:
            for trial in range(50):
                if server.poll() is not None:
                    raise RuntimeError("Cannot start the isolated server")
                try:
                    with urlopen(base+'/health',timeout=1) as test:
                        if test.status==200: break
                except OSError:
                    time.sleep(.1)
            else:
                raise RuntimeError("Isolated server not ready")
            subprocess.run([sys.executable,'tests/qr_flow.py'],cwd=root,env=env,check=True)
        finally:
            server.terminate()

