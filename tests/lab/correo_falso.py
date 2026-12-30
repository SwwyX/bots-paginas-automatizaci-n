"""Servidor SMTP de mentira: recibe correos y los guarda en una carpeta. Nada sale a internet.
Uso: correo_falso.py PUERTO CARPETA. Si el destinatario empieza con 'rebota', lo rechaza."""
import asyncio, pathlib, sys, itertools
puerto, carpeta = int(sys.argv[1]), pathlib.Path(sys.argv[2]); carpeta.mkdir(parents=True, exist_ok=True)
n = itertools.count(1)
async def atender(r, w):
    async def di(t): w.write((t + "\r\n").encode()); await w.drain()
    await di("220 laboratorio")
    while linea := (await r.readline()).decode(errors="replace").strip():
        c = linea.upper()
        if c.startswith("EHLO"): await di("250-laboratorio"); await di("250 AUTH LOGIN PLAIN")
        elif c.startswith("AUTH LOGIN"):
            await di("334 VXNlcm5hbWU6"); u = await r.readline(); await di("334 UGFzc3dvcmQ6"); p = await r.readline()
            await di("235 ok" if p.strip() != b"bWFsYQ==" else "535 clave mala")   # 'mala' en base64
        elif c.startswith("RCPT") and "<REBOTA" in c: await di("550 casilla no existe")
        elif c == "DATA":
            await di("354 dale"); datos = b""
            while (l := await r.readline()) not in (b".\r\n", b""): datos += l
            (carpeta / f"{next(n):05d}.eml").write_bytes(datos); await di("250 guardado")
        elif c == "QUIT": await di("221 chao"); break
        else: await di("250 ok")
    w.close()
async def main():
    async with await asyncio.start_server(atender, "127.0.0.1", puerto) as s: await s.serve_forever()
asyncio.run(main())
