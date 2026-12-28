# ═══════════════════════════════════════════════════════════════
#  Print Bridge — Laundry Production (LAYOUT DA IMAGEM REPLICADO)
# ═══════════════════════════════════════════════════════════════

from http.server import HTTPServer, BaseHTTPRequestHandler
import json, sys, os, subprocess

# ── Carrega config.json ──────────────────────────────────────────
BASE_DIR    = os.path.dirname(os.path.abspath(__file__))
CONFIG_FILE = os.path.join(BASE_DIR, 'config.json')

def load_config() -> dict:
    try:
        with open(CONFIG_FILE, 'r', encoding='utf-8') as f:
            return json.load(f)
    except Exception as e:
        print(f'[AVISO] config.json nao encontrado ou invalido: {e}')
        return {}

cfg          = load_config()
PORT         = cfg.get('port', 3131)
SIMULATE     = cfg.get('simulate', False)
PRINTER_NAME = cfg.get('printer_name', '') # Nome no Windows ou 'USB'
USB_CONFIG   = cfg.get('usb', {"vid": "0x04b8", "pid": "0x0202"})

# ── ESC/POS Builder (LAYOUT DA IMAGEM) ───────────────────────────
def build_escpos(d: dict) -> bytes:
    ESC, GS = b'\x1b', b'\x1d'
    out = bytearray()

    def cmd(*parts):
        for p in parts:
            out.extend(p if isinstance(p, (bytes, bytearray))
                       else p.encode('cp858', errors='replace'))

    id_val      = d.get('id',            '?')
    data_val    = d.get('data',          '?')
    hora_val    = d.get('hora',          '?')
    cliente_val = d.get('cliente_nome',  d.get('cliente', '?'))
    item_val    = d.get('item_nome',     d.get('item',    '?'))
    tara_val    = d.get('tara_valor',    '0')
    bruto_val   = d.get('valor_bruto',   '0')
    liquido_val = d.get('valor_liquido', '0')

    # --- REPLICANDO LAYOUT DA IMAGEM ---
    cmd(ESC + b'@') # Init
    
    # Cabeçalho Centralizado
    cmd(ESC + b'a\x01') 
    cmd('================================\n')
    cmd(ESC + b'!\x08') # Bold
    cmd('REGISTRO DE PESAGEM\n')
    cmd(ESC + b'!\x00') # Normal
    cmd('================================\n\n')
    
    # Informações à Esquerda
    cmd(ESC + b'a\x00')
    cmd(f"ID: {id_val}\n")
    cmd(f"DATA: {data_val}\n")
    cmd(f"HORA: {hora_val}\n\n")
    
    cmd("CLIENTE:\n")
    cmd(f"{cliente_val.upper()}\n\n")
    
    cmd("ITEM:\n")
    cmd(f"{item_val.upper()}\n\n")
    
    cmd('--------------------------------\n')
    cmd("PESO LIQUIDO:\n\n")
    
    # Peso Líquido em Destaque (Fonte Grande)
    cmd(ESC + b'!\x38') # Double Height + Double Width + Bold
    cmd(f"{liquido_val} kg\n")
    cmd(ESC + b'!\x00') # Volta ao normal
    
    cmd('\n--------------------------------\n')
    
    # Rodapé com Bruto e Tara
    cmd(f"PESO BRUTO: {bruto_val}\n")
    cmd(f"TARA: {tara_val}\n")
    cmd('--------------------------------\n')
    
    # Espaço e Corte
    cmd('\n\n\n')
    cmd(GS + b'V\x41\x00') # Cut

    return bytes(out)

# ── Impressão ────────────────────────────────────────────────────
def print_raw(data: bytes):
    if SIMULATE:
        path = os.path.join(BASE_DIR, 'ultimo_ticket.bin')
        with open(path, 'wb') as f: f.write(data)
        print(f'[SIMULADO] Salvo em {path}')
        return

    if PRINTER_NAME.upper() == 'USB':
        try:
            from escpos.printer import Usb
            vid = int(USB_CONFIG['vid'], 16)
            pid = int(USB_CONFIG['pid'], 16)
            p = Usb(vid, pid)
            p._raw(data)
            print("Impresso via USB Direto")
            return
        except Exception as e:
            print(f"Falha USB Direto: {e}. Tentando Spooler...")

    if sys.platform == 'win32':
        try:
            import win32print
            printer = PRINTER_NAME if (PRINTER_NAME and PRINTER_NAME.upper() != 'USB') else win32print.GetDefaultPrinter()
            print(f'Imprimindo via Spooler: {printer}')
            h = win32print.OpenPrinter(printer)
            try:
                win32print.StartDocPrinter(h, 1, ('Pesagem', None, 'RAW'))
                win32print.StartPagePrinter(h)
                win32print.WritePrinter(h, data)
                win32print.EndPagePrinter(h)
                win32print.EndDocPrinter(h)
            finally:
                win32print.ClosePrinter(h)
        except Exception as e:
            print(f"Erro Spooler: {e}")
    else:
        import tempfile
        with tempfile.NamedTemporaryFile(delete=False) as f:
            f.write(data); tmp = f.name
        subprocess.run(['lp', '-o', 'raw', tmp], check=True)
        os.unlink(tmp)

# ── HTTP Handler ─────────────────────────────────────────────────
class Handler(BaseHTTPRequestHandler):
    def log_message(self, fmt, *args): pass
    def _json(self, status: int, body: dict):
        payload = json.dumps(body).encode()
        self.send_response(status)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Access-Control-Allow-Origin', '*')
        self.end_headers()
        self.wfile.write(payload)
    def do_OPTIONS(self):
        self.send_response(204)
        self.send_header('Access-Control-Allow-Origin', '*')
        self.send_header('Access-Control-Allow-Headers', 'Content-Type')
        self.end_headers()
    def do_GET(self):
        if self.path == '/health': self._json(200, {'ok': True})
        else: self._json(404, {'error': 'Not found'})
    def do_POST(self):
        if self.path != '/print': self._json(404, {'error': 'Not found'}); return
        length = int(self.headers.get('Content-Length', 0))
        body = self.rfile.read(length)
        try:
            data = json.loads(body)
            raw = build_escpos(data)
            print_raw(raw)
            self._json(200, {'success': True})
        except Exception as e:
            print(f'Erro: {e}')
            self._json(500, {'success': False, 'message': str(e)})

if __name__ == '__main__':
    print(f'Print Bridge rodando em http://127.0.0.1:{PORT}')
    httpd = HTTPServer(('127.0.0.1', PORT), Handler)
    httpd.serve_forever()
