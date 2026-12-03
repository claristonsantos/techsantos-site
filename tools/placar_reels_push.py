# -*- coding: utf-8 -*-
"""Coleta views de YouTube Shorts e TikTok neste computador e envia ao placar do admin.
Roda 1x por dia pelo Agendador de Tarefas. Log em tools/placar_reels_push.log."""
import json, os, re, subprocess, sys, time, datetime as dt, http.client, urllib.request

AQUI = os.path.dirname(os.path.abspath(__file__))
RAIZ = os.path.dirname(AQUI)
sys.path.insert(0, AQUI)
URL = "https://techsantos.com.br/api_placar_reels.php"
LOG = os.path.join(AQUI, "placar_reels_push.log")
CACHE = os.path.join(AQUI, "placar_reels_shorts.json")  # quais vídeos são Shorts (não muda)


def log(msg):
    with open(LOG, "a", encoding="utf-8") as f:
        f.write(f"{dt.datetime.now():%Y-%m-%d %H:%M:%S} {msg}\n")
    try: print(msg)
    except Exception: pass


def eh_short(vid):
    c = http.client.HTTPSConnection("www.youtube.com", timeout=20)
    c.request("HEAD", "/shorts/" + vid, headers={"User-Agent": "Mozilla/5.0", "Cookie": "SOCS=CAI"})
    st = c.getresponse().status; c.close()
    return st == 200


def youtube():
    from youtube_upload import get_credentials
    from googleapiclient.discovery import build
    y = build("youtube", "v3", credentials=get_credentials())
    up = y.channels().list(part="contentDetails", mine=True).execute()["items"][0]["contentDetails"]["relatedPlaylists"]["uploads"]
    ids, pag = [], None
    while True:
        r = y.playlistItems().list(part="contentDetails", playlistId=up, maxResults=50, pageToken=pag).execute()
        ids += [i["contentDetails"]["videoId"] for i in r["items"]]; pag = r.get("nextPageToken")
        if not pag: break
    ids = list(dict.fromkeys(ids))
    cache = json.load(open(CACHE)) if os.path.exists(CACHE) else {}
    out = []
    for k in range(0, len(ids), 50):
        for v in y.videos().list(part="snippet,statistics,contentDetails,status", id=",".join(ids[k:k + 50])).execute()["items"]:
            m = re.match(r"PT(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?", v["contentDetails"].get("duration", ""))
            dur = sum(int(x or 0) * f for x, f in zip(m.groups(), (3600, 60, 1))) if m else 0
            if v["status"]["privacyStatus"] != "public" or not 0 < dur <= 180: continue
            if v["id"] not in cache: cache[v["id"]] = eh_short(v["id"])
            if not cache[v["id"]]: continue
            s = v["statistics"]
            out.append(dict(id=v["id"], data=v["snippet"]["publishedAt"][:10], texto=v["snippet"]["title"], link="https://youtube.com/shorts/" + v["id"],
                            views=s.get("viewCount", 0), curtidas=s.get("likeCount"), comentarios=s.get("commentCount")))
    json.dump(cache, open(CACHE, "w"))
    return out


def tiktok_lista():
    """O TikTok recusa a listagem às vezes ("secondary user ID"): tenta algumas vezes antes de desistir."""
    erro = ""
    for tentativa in range(6):
        r = subprocess.run([sys.executable.replace("pythonw.exe", "python.exe"), "-m", "yt_dlp", "--flat-playlist", "-J", "https://www.tiktok.com/@clariston_santos"],
                           capture_output=True, text=True, encoding="utf-8", timeout=300, creationflags=getattr(subprocess, "CREATE_NO_WINDOW", 0))
        try:
            e = json.loads(r.stdout)["entries"]
            if e: return e
        except Exception: pass
        erro = (r.stderr or "").strip()[-200:]
        time.sleep(30 * (tentativa + 1))
    raise RuntimeError(erro or "lista vazia")


def tiktok():
    entradas = tiktok_lista()
    out = []
    for x in entradas:
        out.append(dict(id=x["id"], data=dt.date.fromtimestamp(x["timestamp"]).isoformat() if x.get("timestamp") else None,
                        texto=x.get("title") or x.get("description") or "", link=f"https://www.tiktok.com/@clariston_santos/video/{x['id']}",
                        views=x.get("view_count") or 0, curtidas=x.get("like_count"), comentarios=x.get("comment_count"), compartilhamentos=x.get("repost_count")))
    return out


def main():
    dados = {}
    for nome, fn in (("youtube", youtube), ("tiktok", tiktok)):
        try: dados[nome] = fn(); log(f"{nome}: {len(dados[nome])} coletados")
        except Exception as e: log(f"{nome}: ERRO {type(e).__name__}: {str(e)[:200]}")
    if not dados: return 1
    chave = re.search(r"SETUP_KEY['\"]\s*,\s*['\"]([^'\"]+)", open(os.path.join(RAIZ, "config.php"), encoding="utf-8").read()).group(1)
    req = urllib.request.Request(URL, data=json.dumps(dados).encode("utf-8"), headers={"Content-Type": "application/json", "X-Placar-Key": chave, "User-Agent": "placar-reels"})
    for tentativa in range(3):
        try: log("enviado " + urllib.request.urlopen(req, timeout=120).read().decode()); return 0
        except Exception as e: log(f"envio falhou: {type(e).__name__} {getattr(e, 'code', '')}"); time.sleep(60)
    return 1


if __name__ == "__main__":
    sys.exit(main())
