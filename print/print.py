import json
import ctypes
from ctypes import wintypes
import os

# ─────────────────────────────────────────────
# CAMINHOS
# ─────────────────────────────────────────────
BASE_DIR = os.path.dirname(os.path.abspath(__file__))
CONFIG_FILE = os.path.join(BASE_DIR, "..", "Config", "config.json")
PRINT_FILE = os.path.join(BASE_DIR, "print.txt")

# ─────────────────────────────────────────────
# WIN32
# ─────────────────────────────────────────────
winspool = ctypes.WinDLL('winspool.drv')

OpenPrinter = winspool.OpenPrinterW
StartDocPrinter = winspool.StartDocPrinterW
StartPagePrinter = winspool.StartPagePrinter
WritePrinter = winspool.WritePrinter
EndPagePrinter = winspool.EndPagePrinter
EndDocPrinter = winspool.EndDocPrinter
ClosePrinter = winspool.ClosePrinter

class DOC_INFO_1(ctypes.Structure):
    _fields_ = [
        ("pDocName", wintypes.LPWSTR),
        ("pOutputFile", wintypes.LPWSTR),
        ("pDatatype", wintypes.LPWSTR),
    ]

# ─────────────────────────────────────────────
# CONFIG
# ─────────────────────────────────────────────
def load_config():
    with open(CONFIG_FILE, "r", encoding="utf-8") as f:
        return json.load(f)

def load_printer():
    config = load_config()
    return config.get("printer_name", "POS-80 1")

# ─────────────────────────────────────────────
# LER DADOS
# ─────────────────────────────────────────────
def read_data():
    if not os.path.exists(PRINT_FILE):
        return None

    try:
        with open(PRINT_FILE, "r", encoding="utf-8") as f:
            content = f.read().strip()

        os.remove(PRINT_FILE)

        if not content:
            return None

        return json.loads(content)

    except:
        return None

# ─────────────────────────────────────────────
# FORMATAR TEXTO
# ─────────────────────────────────────────────
def montar(data):
    return f"""
\x1b\x40
\x1b\x61\x00
================================
        REGISTRO DE PESAGEM
================================

ID: {data['id']}
DATA: {data['data']}
HORA: {data['hora']}

CLIENTE:
{data['cliente']}

ITEM:
{data['item']}

--------------------------------
PESO LIQUIDO:
\x1d\x21\x11
{data['peso']}
\x1d\x21\x00

--------------------------------
PESO BRUTO: {data['bruto']}
TARA: {data['tara']}
--------------------------------


\x1dV\x41\x10
"""

# ─────────────────────────────────────────────
# IMPRIMIR
# ─────────────────────────────────────────────
def imprimir(printer, texto):
    hPrinter = wintypes.HANDLE()

    if not OpenPrinter(printer, ctypes.byref(hPrinter), None):
        print("Erro ao abrir impressora")
        return

    doc = DOC_INFO_1("Print", None, "RAW")

    if not StartDocPrinter(hPrinter, 1, ctypes.byref(doc)):
        print("Erro ao iniciar impressão")
        return

    StartPagePrinter(hPrinter)

    raw = texto.encode("cp850", errors="replace")
    written = wintypes.DWORD(0)

    WritePrinter(hPrinter, raw, len(raw), ctypes.byref(written))

    EndPagePrinter(hPrinter)
    EndDocPrinter(hPrinter)
    ClosePrinter(hPrinter)

# ─────────────────────────────────────────────
# MAIN
# ─────────────────────────────────────────────
if __name__ == "__main__":
    data = read_data()

    if not data:
        print("Nenhum dado para impressão")
        exit()

    printer = load_printer()
    texto = montar(data)

    imprimir(printer, texto)

    print("OK")