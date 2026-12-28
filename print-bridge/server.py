# ═══════════════════════════════════════════════════════════════
#  Print Bridge — Laundry Production (versão desktop)
#
#  Serviço local de impressão RAW (ESC/POS) pelo spooler do Windows.
#  - Somente biblioteca padrão + ctypes (winspool.drv): funciona com o
#    Python "embeddable" empacotado, sem pip/pywin32/escpos.
#  - Escuta apenas em 127.0.0.1 e exige o token X-LP-Token.
#  - Não executa comandos, não acessa arquivos enviados: só recebe bytes
#    (base64) e o nome de uma impressora que PRECISA existir no Windows.
#  - Só responde sucesso depois que o spooler confirma o trabalho.
#
#  Rotas:
#    GET  /health    → {"ok": true}
#    GET  /printers  → impressoras instaladas + estado
#    POST /print     → {"printer", "data_b64", "doc_name", "wait"}
#
#  Uso: pythonw server.py --port 3131 --data-dir "%LOCALAPPDATA%\LaundryProduction"
#  (o layout do comprovante agora é montado no PHP: Services/Printer/ReceiptBuilder.php)
# ═══════════════════════════════════════════════════════════════

import argparse
import base64
import ctypes
import hmac
import json
import logging
import os
import sys
import threading
import time
from ctypes import wintypes
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from logging.handlers import RotatingFileHandler

VERSION = '2.0.0'
MAX_BODY = 512 * 1024
MAX_DATA = 128 * 1024

log = logging.getLogger('print-bridge')

# ── Win32 / winspool ─────────────────────────────────────────────
IS_WIN = sys.platform == 'win32'
if IS_WIN:
    winspool = ctypes.WinDLL('winspool.drv', use_last_error=True)

    class PRINTER_INFO_2W(ctypes.Structure):
        _fields_ = [
            ('pServerName', wintypes.LPWSTR), ('pPrinterName', wintypes.LPWSTR),
            ('pShareName', wintypes.LPWSTR), ('pPortName', wintypes.LPWSTR),
            ('pDriverName', wintypes.LPWSTR), ('pComment', wintypes.LPWSTR),
            ('pLocation', wintypes.LPWSTR), ('pDevMode', ctypes.c_void_p),
            ('pSepFile', wintypes.LPWSTR), ('pPrintProcessor', wintypes.LPWSTR),
            ('pDatatype', wintypes.LPWSTR), ('pParameters', wintypes.LPWSTR),
            ('pSecurityDescriptor', ctypes.c_void_p), ('Attributes', wintypes.DWORD),
            ('Priority', wintypes.DWORD), ('DefaultPriority', wintypes.DWORD),
            ('StartTime', wintypes.DWORD), ('UntilTime', wintypes.DWORD),
            ('Status', wintypes.DWORD), ('cJobs', wintypes.DWORD), ('AveragePPM', wintypes.DWORD),
        ]

    class JOB_INFO_1W(ctypes.Structure):
        _fields_ = [
            ('JobId', wintypes.DWORD), ('pPrinterName', wintypes.LPWSTR),
            ('pMachineName', wintypes.LPWSTR), ('pUserName', wintypes.LPWSTR),
            ('pDocument', wintypes.LPWSTR), ('pDatatype', wintypes.LPWSTR),
            ('pStatus', wintypes.LPWSTR), ('Status', wintypes.DWORD),
            ('Priority', wintypes.DWORD), ('Position', wintypes.DWORD),
            ('TotalPages', wintypes.DWORD), ('PagesPrinted', wintypes.DWORD),
            ('Submitted', wintypes.WORD * 8),
        ]

    class DOC_INFO_1W(ctypes.Structure):
        _fields_ = [('pDocName', wintypes.LPWSTR), ('pOutputFile', wintypes.LPWSTR), ('pDatatype', wintypes.LPWSTR)]

    winspool.EnumPrintersW.argtypes = [wintypes.DWORD, wintypes.LPWSTR, wintypes.DWORD, ctypes.c_void_p,
                                       wintypes.DWORD, ctypes.POINTER(wintypes.DWORD), ctypes.POINTER(wintypes.DWORD)]
    winspool.GetDefaultPrinterW.argtypes = [wintypes.LPWSTR, ctypes.POINTER(wintypes.DWORD)]
    winspool.OpenPrinterW.argtypes = [wintypes.LPWSTR, ctypes.POINTER(wintypes.HANDLE), ctypes.c_void_p]
    winspool.ClosePrinter.argtypes = [wintypes.HANDLE]
    winspool.StartDocPrinterW.argtypes = [wintypes.HANDLE, wintypes.DWORD, ctypes.POINTER(DOC_INFO_1W)]
    winspool.StartDocPrinterW.restype = wintypes.DWORD
    winspool.StartPagePrinter.argtypes = [wintypes.HANDLE]
    winspool.WritePrinter.argtypes = [wintypes.HANDLE, ctypes.c_void_p, wintypes.DWORD, ctypes.POINTER(wintypes.DWORD)]
    winspool.EndPagePrinter.argtypes = [wintypes.HANDLE]
    winspool.EndDocPrinter.argtypes = [wintypes.HANDLE]
    winspool.GetJobW.argtypes = [wintypes.HANDLE, wintypes.DWORD, wintypes.DWORD, ctypes.c_void_p,
                                 wintypes.DWORD, ctypes.POINTER(wintypes.DWORD)]
    winspool.SetJobW.argtypes = [wintypes.HANDLE, wintypes.DWORD, wintypes.DWORD, ctypes.c_void_p, wintypes.DWORD]
    winspool.GetPrinterW.argtypes = [wintypes.HANDLE, wintypes.DWORD, ctypes.c_void_p, wintypes.DWORD,
                                     ctypes.POINTER(wintypes.DWORD)]

PRINTER_ENUM_LOCAL, PRINTER_ENUM_CONNECTIONS = 0x2, 0x4
PRINTER_ATTRIBUTE_DEFAULT, PRINTER_ATTRIBUTE_WORK_OFFLINE = 0x4, 0x400
JOB_CONTROL_DELETE = 5

PRINTER_STATUS = {  # bits relevantes de PRINTER_INFO_2.Status
    0x1: 'pausada', 0x2: 'erro', 0x4: 'excluindo', 0x8: 'papel atolado', 0x10: 'sem papel',
    0x20: 'alimentação manual', 0x40: 'problema no papel', 0x80: 'offline', 0x400: 'ocupada',
    0x1000: 'bandeja de saída cheia', 0x2000: 'não disponível', 0x40000: 'tampa aberta',
    0x100000: 'intervenção do usuário', 0x400000: 'porta/driver com problema',
}
BLOCKING_PRINTER = 0x1 | 0x2 | 0x4 | 0x8 | 0x10 | 0x40 | 0x80 | 0x1000 | 0x2000 | 0x40000 | 0x100000 | 0x400000

JOB_STATUS = {
    0x1: 'pausado', 0x2: 'erro', 0x4: 'excluindo', 0x8: 'em spool', 0x10: 'imprimindo',
    0x20: 'impressora offline', 0x40: 'sem papel', 0x80: 'impresso', 0x100: 'excluído',
    0x200: 'fila bloqueada', 0x400: 'intervenção do usuário', 0x1000: 'concluído',
}
JOB_FAIL = 0x2 | 0x20 | 0x40 | 0x200 | 0x400 | 0x1 | 0x100
JOB_DONE = 0x80 | 0x1000


def flags_text(value, table):
    return ', '.join(t for bit, t in table.items() if value & bit)


def win_error(prefix):
    code = ctypes.get_last_error()
    return f'{prefix} (código {code}: {ctypes.FormatError(code).strip()})'


def list_printers():
    if not IS_WIN:
        return []
    flags = PRINTER_ENUM_LOCAL | PRINTER_ENUM_CONNECTIONS
    needed, returned = wintypes.DWORD(0), wintypes.DWORD(0)
    winspool.EnumPrintersW(flags, None, 2, None, 0, ctypes.byref(needed), ctypes.byref(returned))
    if needed.value == 0:
        return []
    buf = (ctypes.c_byte * needed.value)()
    if not winspool.EnumPrintersW(flags, None, 2, buf, needed, ctypes.byref(needed), ctypes.byref(returned)):
        raise OSError(win_error('Falha ao listar impressoras'))
    arr = ctypes.cast(buf, ctypes.POINTER(PRINTER_INFO_2W))

    default = ''
    size = wintypes.DWORD(0)
    winspool.GetDefaultPrinterW(None, ctypes.byref(size))
    if size.value:
        dbuf = ctypes.create_unicode_buffer(size.value)
        if winspool.GetDefaultPrinterW(dbuf, ctypes.byref(size)):
            default = dbuf.value

    out = []
    for i in range(returned.value):
        p = arr[i]
        offline = bool(p.Attributes & PRINTER_ATTRIBUTE_WORK_OFFLINE) or bool(p.Status & 0x80)
        out.append({
            'name': p.pPrinterName or '',
            'port': p.pPortName or '',
            'driver': p.pDriverName or '',
            'default': (p.pPrinterName or '') == default,
            'status_code': int(p.Status),
            'status': flags_text(p.Status, PRINTER_STATUS) or ('offline' if offline else 'pronta'),
            'offline': offline,
            'ready': not offline and not (p.Status & BLOCKING_PRINTER),
            'jobs': int(p.cJobs),
        })
    out.sort(key=lambda x: (not x['default'], x['name'].lower()))
    return out


def get_job(handle, job_id):
    needed = wintypes.DWORD(0)
    winspool.GetJobW(handle, job_id, 1, None, 0, ctypes.byref(needed))
    if needed.value == 0:
        return None  # trabalho não existe mais na fila → já foi enviado à impressora
    buf = (ctypes.c_byte * needed.value)()
    if not winspool.GetJobW(handle, job_id, 1, buf, needed, ctypes.byref(needed)):
        return None
    return ctypes.cast(buf, ctypes.POINTER(JOB_INFO_1W))[0].Status


def print_raw(printer_name, data, doc_name, wait):
    """Envia bytes RAW e acompanha o trabalho no spooler. Retorna dict de resultado."""
    printers = {p['name']: p for p in list_printers()}
    if printer_name not in printers:
        return {'success': False, 'status': 'not_found',
                'message': f'Impressora "{printer_name}" não está instalada neste computador.'}
    info = printers[printer_name]
    if not info['ready']:
        return {'success': False, 'status': 'unavailable',
                'message': f'Impressora "{printer_name}" indisponível: {info["status"]}.'}

    handle = wintypes.HANDLE()
    if not winspool.OpenPrinterW(printer_name, ctypes.byref(handle), None):
        return {'success': False, 'status': 'error', 'message': win_error('Não foi possível abrir a impressora')}
    try:
        doc = DOC_INFO_1W(doc_name or 'Laundry Production', None, 'RAW')
        job_id = winspool.StartDocPrinterW(handle, 1, ctypes.byref(doc))
        if not job_id:
            return {'success': False, 'status': 'error', 'message': win_error('Falha ao iniciar o trabalho de impressão')}
        try:
            winspool.StartPagePrinter(handle)
            buf = ctypes.create_string_buffer(data, len(data))
            written = wintypes.DWORD(0)
            ok = winspool.WritePrinter(handle, buf, len(data), ctypes.byref(written))
            winspool.EndPagePrinter(handle)
        finally:
            winspool.EndDocPrinter(handle)
        if not ok or written.value != len(data):
            winspool.SetJobW(handle, job_id, 0, None, JOB_CONTROL_DELETE)
            return {'success': False, 'status': 'error',
                    'message': win_error(f'Falha ao enviar dados ({written.value}/{len(data)} bytes)')}

        # Acompanha o trabalho até sair da fila (impresso) ou falhar.
        deadline = time.monotonic() + max(1, min(30, wait))
        last = 0
        while time.monotonic() < deadline:
            st = get_job(handle, job_id)
            if st is None or st & JOB_DONE:
                return {'success': True, 'status': 'printed', 'job_id': job_id, 'message': 'Impresso com sucesso.'}
            last = st
            if st & JOB_FAIL:
                winspool.SetJobW(handle, job_id, 0, None, JOB_CONTROL_DELETE)
                return {'success': False, 'status': 'failed', 'job_id': job_id,
                        'message': f'A impressora não concluiu o trabalho: {flags_text(st, JOB_STATUS)}. '
                                   'O trabalho foi removido da fila.'}
            time.sleep(0.25)
        # Ainda na fila sem erro: enviado, mas sem confirmação da impressora.
        return {'success': True, 'status': 'queued', 'job_id': job_id,
                'warning': 'Enviado para a fila do Windows, mas a impressora ainda não confirmou '
                           f'({flags_text(last, JOB_STATUS) or "aguardando"}).',
                'message': 'Enviado para a fila de impressão.'}
    finally:
        winspool.ClosePrinter(handle)


# ── Simulação (somente testes automatizados) ─────────────────────
SIM_DIR = os.environ.get('LP_PRINT_SIMULATE_DIR', '')
SIM_PRINTER = '__SIMULADO__'


# ── HTTP ─────────────────────────────────────────────────────────
class Handler(BaseHTTPRequestHandler):
    server_version = 'LPPrintBridge/' + VERSION
    token = ''
    lock = threading.Lock()   # um trabalho por vez (impressoras térmicas não intercalam)

    def log_message(self, fmt, *args):
        pass

    def _json(self, status, body):
        payload = json.dumps(body, ensure_ascii=False).encode('utf-8')
        self.send_response(status)
        self.send_header('Content-Type', 'application/json; charset=utf-8')
        self.send_header('Content-Length', str(len(payload)))
        self.send_header('Cache-Control', 'no-store')
        self.end_headers()
        self.wfile.write(payload)

    def _authorized(self):
        host = (self.headers.get('Host') or '').split(':')[0]
        if host not in ('127.0.0.1', 'localhost'):
            return False
        sent = self.headers.get('X-LP-Token') or ''
        return bool(self.token) and hmac.compare_digest(sent.encode(), self.token.encode())

    def do_GET(self):
        if self.path == '/health':
            return self._json(200, {'ok': True, 'version': VERSION})
        if not self._authorized():
            return self._json(401, {'success': False, 'message': 'Não autorizado.'})
        if self.path == '/printers':
            try:
                printers = list_printers()
                if SIM_DIR:
                    printers.append({'name': SIM_PRINTER, 'port': 'FILE', 'driver': 'simulação', 'default': False,
                                     'status_code': 0, 'status': 'pronta', 'offline': False, 'ready': True, 'jobs': 0})
                return self._json(200, {'success': True, 'printers': printers})
            except Exception as e:
                log.exception('Erro ao listar impressoras')
                return self._json(500, {'success': False, 'message': str(e), 'printers': []})
        return self._json(404, {'success': False, 'message': 'Rota não encontrada.'})

    def do_POST(self):
        if not self._authorized():
            return self._json(401, {'success': False, 'message': 'Não autorizado.'})
        if self.path != '/print':
            return self._json(404, {'success': False, 'message': 'Rota não encontrada.'})
        try:
            length = int(self.headers.get('Content-Length', '0'))
        except ValueError:
            length = -1
        if length <= 0 or length > MAX_BODY:
            return self._json(413, {'success': False, 'message': 'Requisição inválida.'})
        try:
            req = json.loads(self.rfile.read(length))
            printer = req.get('printer')
            data = base64.b64decode(req.get('data_b64') or '', validate=True)
            doc = str(req.get('doc_name') or 'Laundry Production')[:60]
            wait = float(req.get('wait') or 8)
        except Exception:
            return self._json(400, {'success': False, 'message': 'Parâmetros inválidos.'})
        if not isinstance(printer, str) or not printer or len(printer) > 256 or any(ord(c) < 32 for c in printer):
            return self._json(400, {'success': False, 'message': 'Nome de impressora inválido.'})
        if not data or len(data) > MAX_DATA:
            return self._json(400, {'success': False, 'message': 'Conteúdo de impressão inválido.'})

        with self.lock:
            try:
                if SIM_DIR and printer == SIM_PRINTER:
                    path = os.path.join(SIM_DIR, f'job_{int(time.time() * 1000)}.bin')
                    with open(path, 'wb') as f:
                        f.write(data)
                    result = {'success': True, 'status': 'printed', 'message': 'Simulado.', 'file': path}
                elif not IS_WIN:
                    result = {'success': False, 'status': 'error', 'message': 'Impressão suportada somente no Windows.'}
                else:
                    result = print_raw(printer, data, doc, wait)
            except Exception as e:
                log.exception('Erro na impressão')
                result = {'success': False, 'status': 'error', 'message': f'Erro de comunicação com a impressora: {e}'}
        log.info('print printer=%r bytes=%d -> %s %s', printer, len(data), result.get('status'), result.get('message'))
        return self._json(200, result)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--port', type=int, default=int(os.environ.get('LP_BRIDGE_PORT') or 3131))
    ap.add_argument('--data-dir', default=os.environ.get('LP_DATA_DIR') or os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'data'))
    args = ap.parse_args()

    os.makedirs(os.path.join(args.data_dir, 'logs'), exist_ok=True)
    handler = RotatingFileHandler(os.path.join(args.data_dir, 'logs', 'print-bridge.log'), maxBytes=1_000_000,
                                  backupCount=2, encoding='utf-8')
    handler.setFormatter(logging.Formatter('[%(asctime)s] %(levelname)s %(message)s'))
    log.addHandler(handler)
    log.setLevel(logging.INFO)

    token = os.environ.get('LP_BRIDGE_TOKEN', '')
    if not token:
        tfile = os.path.join(args.data_dir, 'bridge.token')
        if os.path.exists(tfile):
            with open(tfile, encoding='utf-8') as f:
                token = f.read().strip()
        else:
            token = os.urandom(24).hex()
            with open(tfile, 'w', encoding='utf-8') as f:
                f.write(token)
    Handler.token = token

    httpd = ThreadingHTTPServer(('127.0.0.1', args.port), Handler)
    httpd.daemon_threads = True
    log.info('Print Bridge %s em http://127.0.0.1:%d', VERSION, args.port)
    try:
        httpd.serve_forever()
    finally:
        httpd.server_close()


if __name__ == '__main__':
    main()
