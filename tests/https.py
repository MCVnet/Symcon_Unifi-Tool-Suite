"""Optional transport test. Requires Python 3, OpenSSL and a PHP CLI with cURL."""
import http.server, json, os, pathlib, ssl, subprocess, tempfile, threading

class Handler(http.server.BaseHTTPRequestHandler):
    def log_message(self, *args):
        pass

    inputs = [{}, {}, []]

    def do_GET(self):
        assert self.path.endswith('/stat/sta')
        self.reply(data=Handler.inputs.pop(0))

    def reply(self, login=False, data=None):
        self.send_response(200)
        if login:
            self.send_header('Set-Cookie','TOKEN=example; Secure; HttpOnly; Path=/')
            self.send_header('X-CSRF-Token','sample-token')
        payload = json.dumps({'meta':{'rc':'ok'},'data':[] if data is None else data}).encode()
        self.send_header('Content-Length',str(len(payload)))
        self.end_headers()
        self.wfile.write(payload)

    def do_POST(self):
        body = json.loads(self.rfile.read(int(self.headers['Content-Length'])))
        if self.path == '/api/auth/login':
            assert body['username'] == 'example'
            self.reply(True)
        else:
            assert self.path == '/proxy/network/api/s/default/cmd/devmgr'
            assert self.headers.get('Cookie') == 'TOKEN=example'
            assert self.headers.get('X-CSRF-Token') == 'sample-token'
            assert body['cmd'] == 'power-cycle'
            self.reply()

with tempfile.TemporaryDirectory() as d:
    os.chdir(pathlib.Path(__file__).resolve().parents[1])
    cert, key = d+'/cert.pem', d+'/key.pem'
    config = pathlib.Path(d+'/openssl.cnf')
    config.write_text('[req]\ndistinguished_name=dn\nx509_extensions=ext\n[dn]\n[ext]\nsubjectAltName=IP:127.0.0.1\nbasicConstraints=CA:TRUE\n')
    subprocess.run(['openssl','req','-x509','-newkey','rsa:2048','-nodes','-days','1','-subj','/CN=localhost','-config',str(config),'-keyout',key,'-out',cert],check=True,stderr=subprocess.DEVNULL)
    server = http.server.HTTPServer(('127.0.0.1',0),Handler)
    tls = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    tls.load_cert_chain(cert,key)
    server.socket = tls.wrap_socket(server.socket,server_side=True)
    threading.Thread(target=server.serve_forever,daemon=True).start()
    php = """
    require 'tests/run.php';
    $c = new UTSController();
    $c->Create();
    $c->props = array_merge($f->props,['Host'=>'127.0.0.1','Legacy'=>false,'Port'=>(int)$argv[1]]);
    $c->ApplyChanges();
    if ($argv[2] === 'untrusted') {
        $message = $c->Sites();
        check(str_contains($message,'Fingerabdruck') && !empty($c->buffers['Candidate']),$message);
    }
    $info = $c->Certificate();
    check(str_contains($info,'sha256//'),$info);
    $candidate = json_decode($c->buffers['Candidate'], true);
    check(substr_count($candidate['display'],chr(10)) === 3,'fingerprint rows');
    check($c->CheckedPin('stale') === '', 'stale pin');
    check(!isset($c->buffers['FormValue']),'stale selection');
    $c->FillPin($candidate['fingerprint']);
    check($c->props['KeyPin'] === '', 'no automatic trust');
    $c->props['KeyPin'] = match($argv[2]) {
        'pinned'=>$c->CheckedPin($candidate['fingerprint']), 'wrong'=>'sha256//'.base64_encode(str_repeat('x',32)), default=>''
    };
    $reply = json_decode($c->ForwardData(json_encode(['DataID'=>UTSBus::REQUEST,'op'=>'cycle','mac'=>$mac,'port'=>3])),true);
    check(isset($reply['data']) === in_array($argv[2],['trusted','pinned']),json_encode($reply));
    if ($argv[2] === 'trusted') {
        $request = json_encode(['DataID'=>UTSBus::REQUEST,'op'=>'clients']);
        check(isset(json_decode($c->ForwardData($request),true)['error']), 'empty object rejected');
        check(json_decode($c->ForwardData($request),true)['data'] === [], 'empty list accepted');
    }
    if ($argv[2] === 'wrong') check(str_contains($reply['error'],'stimmt nicht'), 'pin mismatch');
    """
    for state in ['untrusted','trusted','pinned','wrong']:
        subprocess.run(['php','-d','curl.cainfo='+(cert if state=='trusted' else ''),'-r',php,str(server.server_port),state],check=True)
    server.shutdown()
    print('HTTPS OK')
