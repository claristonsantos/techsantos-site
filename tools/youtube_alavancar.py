# -*- coding: utf-8 -*-
"""Canal Tech Santos: organiza playlists e reescreve descrições dos tutoriais antigos de Power BI.

Uso:
  python tools/youtube_alavancar.py --dry-run   # só mostra o que faria (usa a API só para leitura)
  python tools/youtube_alavancar.py             # aplica (~1.500 unidades de cota)
Backup das descrições originais em tools/youtube_alavancar_backup.json antes de qualquer alteração.
"""
import argparse, json, os, re, sys

sys.path.insert(0, os.path.dirname(__file__))
from youtube_upload import get_credentials
from googleapiclient.discovery import build

AQUI = os.path.dirname(os.path.abspath(__file__))
BACKUP = os.path.join(AQUI, "youtube_alavancar_backup.json")
FABRIC_ESTADO = r"D:\clari\techsantos.com.br\Tech Santos - Documentos\Empresa\Mircosolft Fabric\youtube\estado.json"

PL_POWERBI = "PLrLh4RMPbCfa5x7Z7SdmI7HVUr7_gmZ5D"
PL_FABRIC = "PLrLh4RMPbCfb_yshPnNoyW35vu5pmNGoy"
PLAYLISTS = {
    PL_POWERBI: ("Power BI passo a passo: dicas e tutoriais | Tech Santos BR",
                 "Tutoriais práticos de Power BI em português: atualização automática, Power Query, DAX, DRE, "
                 "compartilhamento e modelagem. Curso completo com certificado: https://techsantos.com.br/curso-power-bi.php"),
    PL_FABRIC: ("Curso Microsoft Fabric grátis (DP-600 e DP-700) | Tech Santos BR",
                "Série completa de Microsoft Fabric em português: OneLake, Lakehouse, Delta, atalhos, espelhamento, "
                "arquitetura medalhão e modelagem dimensional, com foco nas provas DP-600 e DP-700. "
                "Curso completo com exercícios, simulados e certificado: https://techsantos.com.br/curso-microsoft-fabric.php"),
}
NOVA_PL = ("Excel do jeito 2026: tutoriais rápidos | Tech Santos BR",
           "Tutoriais curtos de Excel que resolvem um problema por vídeo: datas, PROCX, SE, tabela dinâmica, porcentagem e mais. "
           "Curso completo de Excel com certificado: https://techsantos.com.br/curso-excel.php")

# tutoriais antigos de Power BI (os que mais trazem gente pela busca), na ordem da playlist
POWERBI = ["iycXz0iMbZA", "iKMHX5S8UL0", "cCHu1YNeoI4", "jSKwhz2gaG8", "-d-n9ib_NB0", "OL3AmvDVMBw",
           "5cifAhyZ1PM", "oM4f5wAixwA", "ZRtKov6v4-E"]
TAGS_EXTRA = ["power bi", "power bi tutorial", "power bi português", "como fazer power bi", "power bi do zero",
              "dax", "power query", "curso power bi", "tech santos"]


def corpo_original(d):
    """Tira o cabeçalho de curso que já existe e o rodapé antigo, devolve só a explicação do vídeo."""
    if "\n---\n" in d:
        d = d.split("\n---\n", 1)[1]
    linhas = [l for l in d.strip().split("\n")
              if not re.search(r"(Se gostou|Em breve mais dicas|ative o sininho|ative as notifica)", l, re.I)]
    t = "\n".join(linhas).strip()
    return re.sub(r"\n{3,}", "\n\n", t)


def nova_descricao(vid, desc, handle):
    utm = f"utm_source=youtube&utm_medium=descricao&utm_campaign=pbi_{vid}"
    return (f"📊 Curso completo de Power BI, do zero ao dashboard (DRE, comercial e RH), com certificado:\n"
            f"https://techsantos.com.br/curso-power-bi.php?{utm}\n"
            f"▶ Assista 3 aulas grátis: https://techsantos.com.br/aula-gratis.php?{utm}\n"
            f"📺 Mais tutoriais de Power BI: https://www.youtube.com/playlist?list={PL_POWERBI}\n\n"
            f"{corpo_original(desc)}\n\n"
            f"Se esse vídeo te ajudou, deixa o seu like e se inscreve no canal:\n"
            f"https://www.youtube.com/{handle}?sub_confirmation=1\n\n"
            f"#PowerBI #PowerQuery #DAX #TechSantos")[:4900]


def itens(y, pl):
    out, tok = [], None
    while True:
        r = y.playlistItems().list(part="contentDetails", playlistId=pl, maxResults=50, pageToken=tok).execute()
        out += [i["contentDetails"]["videoId"] for i in r["items"]]
        tok = r.get("nextPageToken")
        if not tok:
            return out


def main():
    p = argparse.ArgumentParser(); p.add_argument("--dry-run", action="store_true"); a = p.parse_args()
    y = build("youtube", "v3", credentials=get_credentials())
    handle = "@techsantosbr"  # customUrl da API ainda devolve o identificador antigo
    seco = a.dry_run

    # 1) playlists: renomear/descrever
    for pl, (t, d) in PLAYLISTS.items():
        print("playlist", pl, "->", t)
        if not seco:
            y.playlists().update(part="snippet,status", body={"id": pl, "snippet": {"title": t, "description": d, "defaultLanguage": "pt-BR"},
                                                              "status": {"privacyStatus": "public"}}).execute()
    # playlist nova de Excel (só cria se não existir)
    existentes = {x["snippet"]["title"] for x in y.playlists().list(part="snippet", mine=True, maxResults=50).execute()["items"]}
    if NOVA_PL[0] not in existentes:
        print("criar playlist", NOVA_PL[0])
        if not seco:
            y.playlists().insert(part="snippet,status", body={"snippet": {"title": NOVA_PL[0], "description": NOVA_PL[1], "defaultLanguage": "pt-BR"},
                                                              "status": {"privacyStatus": "public"}}).execute()

    # 2) colocar vídeos que faltam nas playlists
    fabric = list(json.load(open(FABRIC_ESTADO)).items()) if os.path.exists(FABRIC_ESTADO) else []
    fabric_ids = []
    for slug, e in fabric:
        m = re.search(r"Video ID: (\S+)", e.get("saida", ""))
        if m: fabric_ids.append(m.group(1))
    for pl, quer in ((PL_POWERBI, POWERBI), (PL_FABRIC, fabric_ids)):
        tem = set(itens(y, pl))
        for v in quer:
            if v in tem: continue
            print("add", v, "->", pl)
            if not seco:
                y.playlistItems().insert(part="snippet", body={"snippet": {"playlistId": pl, "resourceId": {"kind": "youtube#video", "videoId": v}}}).execute()

    # 3) descrições + tags dos tutoriais antigos
    vs = y.videos().list(part="snippet", id=",".join(POWERBI)).execute()["items"]
    bk = json.load(open(BACKUP, encoding="utf-8")) if os.path.exists(BACKUP) else {}
    for v in vs:
        sn = v["snippet"]; nova = nova_descricao(v["id"], sn["description"], handle)
        if seco:
            print("\n=====", v["id"], sn["title"]); print(nova); continue
        if sn["description"] == nova: continue
        bk.setdefault(v["id"], {"title": sn["title"], "description": sn["description"], "tags": sn.get("tags", [])})
        json.dump(bk, open(BACKUP, "w", encoding="utf-8"), ensure_ascii=False, indent=1)
        tags = list(dict.fromkeys((sn.get("tags") or []) + TAGS_EXTRA))[:30]
        body = {"id": v["id"], "snippet": {"title": sn["title"], "categoryId": sn["categoryId"], "description": nova, "tags": tags,
                                           "defaultLanguage": sn.get("defaultLanguage", "pt-BR")}}
        y.videos().update(part="snippet", body=body).execute()
        print("descrição atualizada", v["id"], sn["title"])


if __name__ == "__main__":
    main()
