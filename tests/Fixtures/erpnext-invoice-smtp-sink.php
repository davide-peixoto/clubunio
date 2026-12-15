<?php

// A local, non-relaying SMTP receiver for one synthetic message.
$server = stream_socket_server('tcp://127.0.0.1:0');
if ($server === false) {
    exit(1);
}
echo json_encode(['port' => (int) substr(strrchr(stream_socket_get_name($server, false), ':'), 1)]).PHP_EOL;
flush();
$client = stream_socket_accept($server, 12);
if ($client === false) {
    exit(2);
}
stream_set_timeout($client, 6);
fwrite($client, "220 erpnext-test-sink.example.invalid ESMTP\r\n");
$body = '';
$recipient = null;
while (($line = fgets($client)) !== false) {
    $command = rtrim($line, "\r\n");
    if (str_starts_with($command, 'EHLO ')) {
        fwrite($client, "250 erpnext-test-sink.example.invalid\r\n");
    } elseif ($command === 'MAIL FROM:<clubunio-dev@example.invalid>') {
        fwrite($client, "250 sender accepted\r\n");
    } elseif ($command === 'RCPT TO:<erpnext-smtp-sink@example.invalid>' && $recipient === null) {
        $recipient = $command;
        fwrite($client, "250 recipient accepted\r\n");
    } elseif ($command === 'DATA' && $recipient !== null) {
        fwrite($client, "354 end with dot\r\n");
        while (($part = fgets($client)) !== false && $part !== ".\r\n") {
            $body .= $part;
        }
        if ($part === false) {
            exit(3);
        }
        echo json_encode(['recipient' => $recipient, 'message' => $body], JSON_THROW_ON_ERROR).PHP_EOL;
        flush();
        if (($argv[1] ?? '') === 'lose-final-reply') {
            break;
        }
        fwrite($client, "250 message captured\r\n");
    } elseif ($command === 'QUIT') {
        fwrite($client, "221 goodbye\r\n");
        break;
    } else {
        fwrite($client, "550 unexpected fixture envelope or command\r\n");
        exit(4);
    }
}
fclose($client);
fclose($server);
exit($body === '' ? 5 : 0);
