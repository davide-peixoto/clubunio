"""Stage 264 only. Exercise SMTP on a loopback sink that cannot relay."""
import socketserver, smtplib, threading, json
from email.message import EmailMessage
from email.parser import BytesParser
from email.policy import default
from pathlib import Path


class Sink(socketserver.StreamRequestHandler):
    received=[]
    def handle(self):
        self.request.settimeout(5)
        self.wfile.write(b"220 localhost\r\n")
        for command in (b"ehlo ",b"mail from:<office@auenblick.example.invalid>",b"rcpt to:<test@example.invalid>",b"data"):
            if not self.rfile.readline(1024).lower().startswith(command):
                return
            self.wfile.write(b"354 continue\r\n" if command==b"data" else b"250 OK\r\n")
        data=bytearray()
        while len(data)<5000000:
            line=self.rfile.readline(2048)
            if not line:
                return
            if line==b".\r\n":
                message=BytesParser(policy=default).parsebytes(bytes(data))
                self.received.append((message["From"],[message["To"]],message.get_content()))
                self.wfile.write(b"250 OK\r\n")
                if self.rfile.readline(512).lower().startswith(b"quit"):
                    self.wfile.write(b"221 bye\r\n")
                return
            data.extend(line[1:] if line.startswith(b"..") else line)


def main():
    if Path.cwd()!=Path("/opt/clubunio-erp-stage-264") or json.loads(Path("secrets/job.json").read_text())["tenant"]!=264:
        raise ValueError("acceptance only")
    msg=EmailMessage()
    msg["From"]="office@auenblick.example.invalid"
    msg["To"]="test@example.invalid"
    msg["Subject"]="Stage 264"
    html=Path("secrets/acceptance.html").read_text()
    msg.set_content(html,subtype="html")
    with socketserver.TCPServer(("127.0.0.1",0),Sink) as sink:
        threading.Thread(target=sink.handle_request,daemon=True).start()
        with smtplib.SMTP(*sink.server_address,timeout=5) as client:
            client.send_message(msg)
    if len(Sink.received)!=1 or Sink.received[0][:2]!=(msg["From"],[msg["To"]]) or not all(
            s in Sink.received[0][2] for s in ("Mitgliedschaft","Anlass")):
        raise RuntimeError("SMTP receipt mismatch")
    print("Stage SMTP loopback receipt OK")


if __name__=="__main__":
    main()
