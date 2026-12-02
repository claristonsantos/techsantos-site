# -*- coding: utf-8 -*-
"""Sobe (ou atualiza) um tutorial de Excel do canal Tech Santos no padrão do canal.

Descrição: resumo + planilha para baixar + fórmulas do vídeo (tiradas da aula do motor.py) + curso + playlist + inscrever.
Thumbnail, playlist "Excel do jeito 2026", aviso de voz gerada por IA.

  python tools/youtube_tutorial_excel.py novo  D:/clari/excel-curso/aulas/yt02_se_condicoes.py --titulo "..." --resumo "..." --publicar 2026-12-08T12:00:00-03:00 --thumb ...
  python tools/youtube_tutorial_excel.py descr VIDEO_ID D:/clari/excel-curso/aulas/yt01_dias_datas.py --resumo "..."   # só reescreve a descrição
A planilha precisa estar publicada em materiais/excel/<ID>.xlsx (gerar com D:/clari/excel-curso/gerar_planilha_yt.py + git push).
"""
import argparse, importlib.util, os, sys

sys.path.insert(0, os.path.dirname(__file__))
from youtube_upload import get_credentials
from googleapiclient.discovery import build
from googleapiclient.http import MediaFileUpload

HANDLE = "@techsantosbr"
PL_TITULO = "Excel do jeito 2026"


def aula(path):
    s = importlib.util.spec_from_file_location("a", path); a = importlib.util.module_from_spec(s); s.loader.exec_module(a); return a


def formulas(a):
    out = []
    for seg in a.SEG:
        if seg[0] != "excel": continue
        for _, acoes in seg[1]:
            for x in acoes:
                if x[0] == "type" and x[1].strip().startswith("=") and x[1].strip() not in out: out.append(x[1].strip())
    return out


def descricao(a, resumo, pl):
    utm = f"utm_source=youtube&utm_medium=descricao&utm_campaign={a.ID}"
    fl = formulas(a)
    # a descrição do YouTube não aceita "<" nem ">": usa os sinais largos e avisa (a fórmula exata está na planilha)
    fs = "\n".join(f"• {f.replace('<', '＜').replace('>', '＞')}" for f in fl)
    if any(c in f for f in fl for c in "<>"):
        fs += "\n(O YouTube não aceita os sinais de maior e menor aqui: ao copiar, troque ＞ e ＜ pelos sinais comuns do teclado, ou baixe a planilha.)"
    # aulas sem fórmula (ex.: lista suspensa) trazem o passo a passo em PASSOS; senão lista as fórmulas digitadas
    passos = getattr(a, "PASSOS", None)
    bloco = f"Passo a passo do vídeo:\n{passos}" if passos else f"Fórmulas usadas no vídeo:\n{fs}"
    pronta = "com tudo pronto" if passos else "com as fórmulas prontas"
    return (f"{resumo}\n\n"
            f"📥 Baixe a planilha deste vídeo ({pronta}):\nhttps://techsantos.com.br/materiais/excel/{a.ID}.xlsx?v=2\n\n"
            f"{bloco}\n\n"
            f"📗 Curso completo de Excel, do básico às macros, com certificado:\nhttps://techsantos.com.br/curso-excel.php?{utm}\n"
            f"📺 Mais tutoriais de Excel: https://www.youtube.com/playlist?list={pl}\n\n"
            f"Se esse vídeo te ajudou, deixa o seu like e se inscreve no canal:\nhttps://www.youtube.com/{HANDLE}?sub_confirmation=1\n\n"
            f"#Excel #ExcelDicas #TechSantos")[:4900]


def main():
    p = argparse.ArgumentParser(); p.add_argument("modo", choices=["novo", "descr"]); p.add_argument("args", nargs="+")
    p.add_argument("--titulo"); p.add_argument("--resumo", required=True); p.add_argument("--publicar"); p.add_argument("--thumb")
    p.add_argument("--tags", default="excel,excel tutorial,excel fórmulas,tech santos")
    o = p.parse_args()
    y = build("youtube", "v3", credentials=get_credentials())
    pl = [x["id"] for x in y.playlists().list(part="snippet", mine=True, maxResults=50).execute()["items"] if x["snippet"]["title"].startswith(PL_TITULO)][0]
    if o.modo == "descr":
        vid, a = o.args[0], aula(o.args[1])
        sn = y.videos().list(part="snippet", id=vid).execute()["items"][0]["snippet"]
        y.videos().update(part="snippet", body={"id": vid, "snippet": {"title": sn["title"], "categoryId": sn["categoryId"], "tags": sn.get("tags", []),
                                                                       "defaultLanguage": "pt-BR", "description": descricao(a, o.resumo, pl)}}).execute()
        print("descrição atualizada", vid); return
    a = aula(o.args[0]); mp4 = os.path.join(os.path.dirname(os.path.dirname(o.args[0])), "export", a.SAIDA)
    body = {"snippet": {"title": o.titulo, "description": descricao(a, o.resumo, pl), "tags": o.tags.split(","), "categoryId": "27",
                        "defaultLanguage": "pt-BR", "defaultAudioLanguage": "pt-BR"},
            "status": {"privacyStatus": "private", "selfDeclaredMadeForKids": False, "containsSyntheticMedia": True}}
    if o.publicar: body["status"]["publishAt"] = o.publicar
    vid = y.videos().insert(part="snippet,status", body=body, media_body=MediaFileUpload(mp4, chunksize=-1, resumable=True)).execute()["id"]
    if o.thumb: y.thumbnails().set(videoId=vid, media_body=MediaFileUpload(o.thumb)).execute()
    y.playlistItems().insert(part="snippet", body={"snippet": {"playlistId": pl, "resourceId": {"kind": "youtube#video", "videoId": vid}}}).execute()
    print("video", vid, "https://youtube.com/watch?v=" + vid)


if __name__ == "__main__":
    main()
