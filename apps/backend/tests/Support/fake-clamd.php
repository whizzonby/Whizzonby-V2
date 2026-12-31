<?php

/*
 * A minimal stand-in for the ClamAV daemon, used only by tests (Sprint 6 §3.5). It speaks the
 * clamd INSTREAM protocol on 127.0.0.1 and answers like clamd does, so the real ClamdScanner
 * client is exercised over a real socket. It is NOT a virus scanner: it recognises only the EICAR
 * test string. Real ClamAV must still be verified on Linux staging (docs/operations).
 *
 *   php fake-clamd.php ok     reply "stream: OK", or "... FOUND" for the EICAR test file
 *   php fake-clamd.php hang   accept the stream and never reply (timeout testing)
 *   php fake-clamd.php error  reply with a clamd error line
 *
 * Prints the listening port on the first line, then serves connections until killed.
 */

$mode = $argv[1] ?? 'ok';
$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if ($server === false) {
    fwrite(STDERR, "cannot listen: {$errstr}\n");
    exit(1);
}
$name = stream_socket_get_name($server, false);
echo substr((string) $name, strrpos((string) $name, ':') + 1).PHP_EOL;
flush();

// The EICAR signature, assembled at run time so this file is not itself flagged by antivirus.
$eicar = base64_decode('WDVPIVAlQEFQWzRcUFpYNTQoUF4pN0NDKTd9JEVJQ0FSLVNUQU5EQVJELUFOVElWSVJVUy1URVNULUZJTEUhJEgrSCo=');

while ($conn = @stream_socket_accept($server, 60)) {
    $command = fread($conn, 10);
    $data = '';
    if ($command === "zINSTREAM\0") {
        while (! feof($conn)) {
            $len = fread($conn, 4);
            if ($len === false || strlen($len) < 4) {
                break;
            }
            $n = unpack('N', $len)[1];
            if ($n === 0) {
                break;
            }
            $chunk = '';
            while (strlen($chunk) < $n && ! feof($conn)) {
                $chunk .= fread($conn, $n - strlen($chunk));
            }
            $data .= $chunk;
        }
    }
    if ($mode === 'hang') {
        sleep(30);
    } elseif ($mode === 'error') {
        fwrite($conn, "INSTREAM size limit exceeded. ERROR\0");
    } else {
        fwrite($conn, str_contains($data, $eicar) ? "stream: Eicar-Test-Signature FOUND\0" : "stream: OK\0");
    }
    fclose($conn);
}
