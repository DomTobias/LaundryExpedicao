<?php
/**
 * Secret — proteção de segredos locais com a DPAPI do Windows (CryptProtectData),
 * vinculada ao usuário do Windows. Usa a extensão FFI (habilitada no php.ini empacotado).
 *
 * Formato armazenado: "dpapi:<base64>". Sem FFI/Windows, protect() retorna null e o
 * chamador decide (o aplicativo grava a senha somente no config.json do perfil do usuário).
 */
final class Secret
{
    private static $crypt = null;
    private static $kernel = null;

    public static function available(): bool
    {
        return PHP_OS_FAMILY === 'Windows' && extension_loaded('ffi') && self::init();
    }

    private static function init(): bool
    {
        if (self::$crypt) return true;
        try {
            $blob = 'typedef struct { unsigned long cbData; unsigned char* pbData; } DATA_BLOB;';
            self::$crypt = FFI::cdef($blob . '
                int CryptProtectData(DATA_BLOB* pDataIn, const void* szDataDescr, DATA_BLOB* pOptionalEntropy,
                                     void* pvReserved, void* pPromptStruct, unsigned long dwFlags, DATA_BLOB* pDataOut);
                int CryptUnprotectData(DATA_BLOB* pDataIn, void** ppszDataDescr, DATA_BLOB* pOptionalEntropy,
                                       void* pvReserved, void* pPromptStruct, unsigned long dwFlags, DATA_BLOB* pDataOut);
            ', 'crypt32.dll');
            self::$kernel = FFI::cdef('void* LocalFree(void* hMem);', 'kernel32.dll');
            return true;
        } catch (Throwable) {
            self::$crypt = null;
            return false;
        }
    }

    public static function protect(string $plain): ?string
    {
        if (!self::available()) return null;
        $out = self::call('CryptProtectData', $plain);
        return $out === null ? null : 'dpapi:' . base64_encode($out);
    }

    public static function unprotect(string $stored): ?string
    {
        if (!str_starts_with($stored, 'dpapi:') || !self::available()) return null;
        $bin = base64_decode(substr($stored, 6), true);
        if ($bin === false) return null;
        return self::call('CryptUnprotectData', $bin);
    }

    private static function call(string $fn, string $input): ?string
    {
        $c   = self::$crypt;
        $len = strlen($input);
        $buf = $c->new("unsigned char[" . max(1, $len) . "]", false);
        FFI::memcpy($buf, $input, $len);

        $in  = $c->new('DATA_BLOB');
        $in->cbData = $len;
        $in->pbData = $c->cast('unsigned char*', $buf);
        $out = $c->new('DATA_BLOB');

        // 0x1 = CRYPTPROTECT_UI_FORBIDDEN
        $ok = $c->$fn(FFI::addr($in), null, null, null, null, 0x1, FFI::addr($out));
        FFI::free($buf);
        if (!$ok) return null;

        $result = FFI::string($out->pbData, $out->cbData);
        self::$kernel->LocalFree($out->pbData);
        return $result;
    }
}
