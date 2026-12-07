"""Builds the Serap tutorial film (HyperFrames). Run: python build_film.py

Every scene is a rebuilt screen recording: real screenshots from the FigCraft design,
with live HTML overlays (typing, dropdowns, upload progress, checkbox, toast) placed in
design coordinates (1536x1024; screenshots are 1.25x). compositions/intro-laptop.html is
hand-built and not generated here.
"""
import json
from pathlib import Path

from PIL import Image

ROOT = Path(__file__).parent
K = 1.25
TEAL, TEAL_D, ORANGE, INK, MUTED = "#0C6F7D", "#095C68", "#FB8411", "#101B29", "#3D5362"
_IMG = {}


def sample(img, x, y):
    if img not in _IMG:
        _IMG[img] = Image.open(ROOT / "assets" / img).convert("RGB")
    r, g, b = _IMG[img].getpixel((int(x * K), int(y * K)))
    return f"#{r:02X}{g:02X}{b:02X}"


def js(v):
    return json.dumps(v, ensure_ascii=False)


def cam_xy(f, s):
    x = 960 - f[0] * K * s
    y = 540 - f[1] * K * s
    x = min(0, max(1920 - 1920 * s, x))
    y = min(0, max(1080 - 1280 * s, y))
    return round(x, 1), round(y, 1)


HOME = (768, 432)  # camera focus that shows the screenshot top-left at scale 1 (x=0, y=0)

CSS = """
#root { position:absolute; inset:0; overflow:hidden; background:#E9F0F3; font-family:Inter, sans-serif; }
#root .cam { position:absolute; left:0; top:0; width:1920px; height:1280px; transform-origin:0 0; }
#root .ui { position:absolute; left:0; top:0; width:1536px; height:1024px; transform:scale(1.25); transform-origin:0 0; }
#root .pg { position:absolute; left:0; top:0; width:1536px; height:1024px; }
#root .pg > img { position:absolute; left:0; top:0; width:1536px; height:1024px; }
#root .ov { position:absolute; box-sizing:border-box; }
#root .txt15 { font-size:15px; font-weight:500; color:#101B29; white-space:nowrap; }
#root .ph { color:#7A8A94; font-weight:400; }
#root .caret { display:inline-block; width:1.5px; height:18px; background:#0C6F7D; vertical-align:-3px; margin-left:1px; opacity:0; }
#root .focus { position:absolute; border:2px solid #0C6F7D; border-radius:12px; box-shadow:0 0 0 4px rgba(12,111,125,0.16); opacity:0; }
#root .hl { position:absolute; border:2px solid #FB8411; border-radius:18px; box-shadow:0 0 0 6px rgba(251,132,17,0.16), 0 18px 40px rgba(8,30,36,0.12); opacity:0; }
#root .menu { position:absolute; background:#FFFFFF; border:1px solid #DCE5E9; border-radius:12px; box-shadow:0 18px 40px rgba(8,30,36,0.18); padding:6px; opacity:0; transform-origin:50% 0; }
#root .item { height:38px; border-radius:8px; display:flex; align-items:center; gap:10px; padding:0 12px; font-size:15px; font-weight:500; color:#101B29; }
#root .item b { font-weight:700; }
#root .item i { font-style:normal; color:#3D5362; font-size:13px; }
#root .hov { background:#E8F4F6; }
#root .cur { position:absolute; left:0; top:0; width:26px; height:26px; transform-origin:0 0; z-index:50; opacity:0; }
#root .cur svg { width:26px; height:26px; transform-origin:4px 3px; display:block; }
#root .rip { position:absolute; width:36px; height:36px; margin:-18px 0 0 -18px; border-radius:18px; border:3px solid #FB8411; opacity:0; z-index:49; }
#root .spin { display:inline-block; width:15px; height:15px; border-radius:50%; border:2px solid rgba(255,255,255,0.35); border-top-color:#FFFFFF; vertical-align:-3px; margin-right:8px; }
#root .chip { position:absolute; left:40px; top:34px; display:flex; align-items:center; gap:16px; padding:12px 26px 12px 12px; border-radius:40px; background:#0A3A43; box-shadow:0 16px 40px rgba(4,24,30,0.30); z-index:60; }
#root .chip .no { width:46px; height:46px; border-radius:23px; background:#FB8411; color:#FFFFFF; font-size:28px; font-weight:900; display:flex; align-items:center; justify-content:center; }
#root .chip .tt { color:#FFFFFF; font-size:30px; font-weight:700; }
#root .chip .of { color:#9CC9D1; font-size:28px; font-weight:400; }
#root .cap { position:absolute; left:192px; bottom:108px; z-index:60; }
#root .cap-in { display:flex; align-items:baseline; gap:18px; max-width:1300px; padding:24px 34px; border-radius:22px; background:rgba(10,58,67,0.96); box-shadow:0 24px 60px rgba(4,24,30,0.35); }
#root .cap-in .n { color:#FFB46A; font-size:30px; font-weight:700; }
#root .cap-in .t { color:#FFFFFF; font-size:40px; font-weight:700; line-height:1.2; }
"""

CURSOR_SVG = '<svg viewBox="0 0 26 26"><path d="M4 3 L4 21 L9 16.5 L12.5 24 L16 22.5 L12.6 15.2 L19.5 15.2 Z" fill="#FFFFFF" stroke="#0A1C22" stroke-width="1.6" stroke-linejoin="round"/></svg>'


class Scene:
    def __init__(self, sid, dur, no, title):
        self.sid, self.dur, self.no, self.title = sid, dur, no, title
        self.pages, self.cur_page = [], None
        self.ov = {}  # page -> overlay html list
        self.top = []  # overlays above pages, inside .ui
        self.tl = []
        self.caps = []
        self.sfx = []  # (t, kind, dur)
        self.s = 1.0
        self.cx, self.cy = 1300, 900
        self.nrip = 0
        self.tl.append(f'tl.set("#{sid}-cam", {js({"x": 0, "y": 0, "scale": 1})}, 0);')

    # pages -----------------------------------------------------------------
    def page(self, name, img, t=None, fade=0.3):
        self.pages.append((name, img))
        self.ov.setdefault(name, [])
        pid = f"{self.sid}-pg-{name}"
        if t is None:
            self.tl.append(f'tl.set("#{pid}", {js({"opacity": 1})}, 0);')
        else:
            self.tl.append(f'tl.fromTo("#{pid}", {js({"opacity": 0})}, {js({"opacity": 1, "duration": fade, "ease": "power1.out", "immediateRender": False})}, {t});')
            if self.cur_page:
                self.tl.append(f'tl.set("#{self.sid}-pg-{self.cur_page}", {js({"opacity": 0})}, {round(t + fade, 2)});')
        self.cur_page = name
        return pid

    def add(self, html, page=None):
        (self.ov[page] if page else self.top).append(html)

    def cover(self, eid, x, y, w, h, page, img=None, r=0, bg=None, inner="", style=""):
        bg = bg or sample(img, x + 2, y + 2)
        self.add(f'<div id="{self.sid}-{eid}" class="ov" style="left:{x}px;top:{y}px;width:{w}px;height:{h}px;border-radius:{r}px;background:{bg};{style}">{inner}</div>', page)
        return f"#{self.sid}-{eid}"

    # camera + cursor ---------------------------------------------------------
    def cam(self, t, f, s, d=1.1, ease="power2.inOut"):
        x, y = cam_xy(f, s)
        self.tl.append(f'tl.to("#{self.sid}-cam", {js({"x": x, "y": y, "scale": s, "duration": d, "ease": ease})}, {t});')
        self.tl.append(f'tl.to("#{self.sid}-cur", {js({"scale": round(1 / s, 3), "duration": d, "ease": ease})}, {t});')
        self.s, self.f = s, f

    def drift(self, t, d, ds=0.05):
        """Slow push-in on the current focus while the viewer reads a still screen."""
        self.cam(t, self.f, round(self.s * (1 + ds), 3), d=d, ease="none")

    def cursor_in(self, t, x, y):
        self.cx, self.cy = x, y
        self.tl.append(f'tl.set("#{self.sid}-cur", {js({"x": x, "y": y, "scale": round(1 / self.s, 3)})}, 0);')
        self.tl.append(f'tl.to("#{self.sid}-cur", {js({"opacity": 1, "duration": 0.25})}, {t});')

    def move(self, t, x, y, d=0.75):
        self.tl.append(f'tl.to("#{self.sid}-cur", {js({"x": x, "y": y, "duration": d, "ease": "power3.inOut"})}, {t});')
        self.cx, self.cy = x, y
        return t + d

    def click(self, t, sound=True):
        self.tl.append(f'tl.to("#{self.sid}-cur svg", {js({"scale": 0.82, "duration": 0.08, "ease": "power2.out"})}, {t});')
        self.tl.append(f'tl.to("#{self.sid}-cur svg", {js({"scale": 1, "duration": 0.16, "ease": "power2.out"})}, {round(t + 0.1, 2)});')
        rid = f"{self.sid}-rip{self.nrip}"
        self.nrip += 1
        self.add(f'<div id="{rid}" class="rip" style="left:{self.cx}px;top:{self.cy}px"></div>')
        self.tl.append(f'tl.fromTo("#{rid}", {js({"scale": 0.3, "opacity": 0.9})}, {js({"scale": 1.5, "opacity": 0, "duration": 0.55, "ease": "power2.out", "immediateRender": False})}, {t});')
        if sound:
            self.sfx.append((t, "click", 0.4))

    # widgets ---------------------------------------------------------------
    def typed(self, eid, text, placeholder=""):
        chars = "".join(f'<span class="ch" style="display:none">{c}</span>' for c in text)
        ph = f'<span class="ph" id="{self.sid}-{eid}-ph">{placeholder}</span>' if placeholder else ""
        return f'{ph}<span id="{self.sid}-{eid}-tx">{chars}</span><span class="caret" id="{self.sid}-{eid}-caret"></span>'

    def type(self, t, eid, text, cps=12.0, sound=True):
        base = f"#{self.sid}-{eid}"
        self.tl.append(f'tl.set("{base}-ph", {js({"display": "none"})}, {t});')
        step = 1 / cps
        for i in range(len(text)):
            self.tl.append(f'tl.set("{base}-tx .ch:nth-child({i + 1})", {js({"display": "inline"})}, {round(t + 0.05 + i * step, 3)});')
        end = t + 0.05 + len(text) * step
        if sound:
            self.sfx.append((t, "type", round(min(1.5, end - t + 0.1), 2)))
        return end

    def caret(self, t0, t1, eid):
        n = max(0, int((t1 - t0) / 0.5) - 1)
        self.tl.append(f'tl.fromTo("#{self.sid}-{eid}-caret", {js({"opacity": 1})}, {js({"opacity": 0, "duration": 0.5, "ease": "steps(1)", "repeat": n, "yoyo": True, "immediateRender": False})}, {t0});')
        self.tl.append(f'tl.set("#{self.sid}-{eid}-caret", {js({"opacity": 0})}, {t1});')

    def show(self, t, sel, d=0.25, frm=None, to=None):
        frm = frm or {"opacity": 0}
        to = dict(to or {"opacity": 1}, duration=d, ease="power2.out", immediateRender=False)
        self.tl.append(f'tl.fromTo("{sel}", {js(frm)}, {js(to)}, {t});')

    def hide(self, t, sel, d=0.2):
        self.tl.append(f'tl.to("{sel}", {js({"opacity": 0, "duration": d})}, {t});')

    def raw(self, line):
        self.tl.append(line)

    def cap(self, t, text, until=None):
        self.caps.append([t, text, until])

    def sound(self, t, kind, d):
        self.sfx.append((t, kind, d))

    # output ----------------------------------------------------------------
    def html(self):
        sid = self.sid
        pages = []
        for name, img in self.pages:
            pages.append(f'<div id="{sid}-pg-{name}" class="pg" style="opacity:0"><img src="assets/{img}" alt="">{"".join(self.ov[name])}</div>')
        caps = sorted(self.caps)
        cap_html = []
        for i, (t, text, until) in enumerate(caps):
            end = until or (caps[i + 1][0] if i + 1 < len(caps) else self.dur)
            cid = f"{sid}-cap{i}"
            cap_html.append(f'<div id="{cid}" class="clip cap" data-start="{t:.2f}" data-duration="{end - t:.2f}"><div class="cap-in"><span class="n">{self.no}.{i + 1}</span><span class="t">{text}</span></div></div>')
            self.tl.append(f'tl.fromTo("#{cid} .cap-in", {js({"opacity": 0, "y": 22})}, {js({"opacity": 1, "y": 0, "duration": 0.4, "ease": "power3.out"})}, {t:.2f});')
        self.tl.append(f'tl.fromTo("#{sid}-chip", {js({"opacity": 0, "x": -30})}, {js({"opacity": 1, "x": 0, "duration": 0.5, "ease": "power3.out"})}, 0.15);')
        tl = "\n    ".join(self.tl)
        return f'''<template>
  <style>{CSS}</style>
  <div id="root" data-composition-id="{sid}" data-width="1920" data-height="1080">
    <div id="{sid}-cam" class="cam" data-layout-allow-overflow data-layout-allow-occlusion>
      <div class="ui" data-layout-allow-overflow data-layout-allow-overlap data-layout-ignore>
        {"".join(pages)}
        {"".join(self.top)}
        <div id="{sid}-cur" class="cur">{CURSOR_SVG}</div>
      </div>
    </div>
    <div id="{sid}-chip" class="chip"><span class="no">{self.no}</span><span class="tt">{self.title}</span><span class="of">· langkah {self.no} dari 7</span></div>
    {"".join(cap_html)}
  </div>
  <script>
    const tl = gsap.timeline({{ paused: true }});
    {tl}
    window.__timelines["{sid}"] = tl;
  </script>
</template>
'''


def field_cover(sc, eid, x, y, w, h, page, img, text, placeholder):
    inner = f'<div class="txt15" style="position:absolute;left:7px;top:{(h - 18) / 2}px;line-height:18px">{sc.typed(eid, text, placeholder)}</div>'
    sc.cover(eid, x, y, w, h, page, img, inner=inner)


# =========================================================================== scenes
def login():
    sc = Scene("login", 9.6, 1, "Masuk ke Serap")
    sc.page("login", "login.png")
    img = "login.png"
    field_cover(sc, "npp", 945, 380, 440, 40, "login", img, "82451907", "Masukkan NPP")
    field_cover(sc, "pwd", 945, 474, 440, 40, "login", img, "••••••••••", "")
    sc.add(f'<div id="login-f1" class="focus" style="left:906px;top:376px;width:484px;height:48px"></div>', "login")
    sc.add(f'<div id="login-f2" class="focus" style="left:906px;top:470px;width:484px;height:48px"></div>', "login")
    sc.add(f'<div id="login-btn" class="ov" style="left:908px;top:596px;width:480px;height:40px;border-radius:12px;background:{TEAL_D};opacity:0;display:flex;align-items:center;justify-content:center;color:#fff;font-size:15px;font-weight:600"><span class="spin" id="login-spin"></span>Memeriksa…</div>', "login")
    sc.page("memuat", "memuat.png", t=6.6, fade=0.25)
    sc.add('<div class="ov" style="left:266px;top:96px;width:1243px;height:862px;overflow:hidden;border-radius:18px"><div id="login-shim" style="position:absolute;top:0;left:0;width:260px;height:862px;background:linear-gradient(90deg,rgba(255,255,255,0),rgba(255,255,255,0.75),rgba(255,255,255,0));"></div></div>', "memuat")
    sc.page("ringkasan", "ringkasan.png", t=8.7, fade=0.4)

    sc.cam(0.5, (1148, 520), 1.55, d=1.2)
    sc.cursor_in(0.6, 1330, 760)
    sc.cap(0.6, "Ketik NPP Anda di kolom pertama.")
    t = sc.move(0.8, 1000, 402, 0.8)
    sc.click(t)
    sc.show(t, "#login-f1", 0.15)
    t2 = sc.type(t + 0.25, "npp", "82451907", cps=11)
    sc.caret(t + 0.05, 3.0, "npp")
    sc.cap(2.9, "Lalu ketik kata sandi.")
    t = sc.move(2.9, 1000, 496, 0.55)
    sc.click(t)
    sc.hide(t, "#login-f1", 0.12)
    sc.show(t, "#login-f2", 0.15)
    t3 = sc.type(t + 0.2, "pwd", "••••••••••", cps=14)
    sc.caret(t + 0.05, 5.0, "pwd")
    sc.cap(4.85, "Klik Masuk.")
    t = sc.move(4.85, 1150, 618, 0.6)
    sc.click(t)
    sc.hide(t, "#login-f2", 0.12)
    sc.show(t + 0.05, "#login-btn", 0.12)
    sc.raw(f'tl.fromTo("#login-spin", {js({"rotation": 0})}, {js({"rotation": 540, "duration": 1.2, "ease": "none", "immediateRender": False})}, {t + 0.05});')
    sc.cam(5.9, HOME, 1.0, d=1.0)
    sc.hide(5.9, "#login-cur", 0.3)
    sc.cap(6.7, "Serap memuat saldo terbaru…")
    sc.raw(f'tl.fromTo("#login-shim", {js({"x": -300})}, {js({"x": 1300, "duration": 0.9, "ease": "none", "repeat": 1, "immediateRender": False})}, 6.75);')
    return sc


def ringkasan():
    sc = Scene("ringkasan", 13.0, 2, "Baca ringkasan")
    sc.page("main", "ringkasan.png")
    cards = [(267, 186, 405, 153), (692, 186, 393, 153), (1105, 186, 404, 153)]
    for i, (x, y, w, h) in enumerate(cards):
        sc.add(f'<div id="ringkasan-h{i}" class="hl" style="left:{x - 3}px;top:{y - 3}px;width:{w + 6}px;height:{h + 6}px"></div>', "main")
    sc.add('<div id="ringkasan-h3" class="hl" style="left:264px;top:355px;width:706px;height:288px"></div>', "main")
    sc.add('<div id="ringkasan-h4" class="hl" style="left:981px;top:355px;width:531px;height:288px"></div>', "main")
    sc.add('<div id="ringkasan-h5" class="hl" style="left:1037px;top:660px;width:475px;height:300px"></div>', "main")
    sc.add('<div id="ringkasan-nav" class="ov" style="left:23px;top:348px;width:198px;height:47px;border-radius:13px;background:rgba(255,255,255,0.16);opacity:0"></div>', "main")
    sc.page("next", "unggah.png", t=12.6, fade=0.25)

    sc.cam(0.3, (888, 262), 1.45, d=1.2)
    sc.cursor_in(0.9, 600, 430)
    sc.cap(0.6, "Tiga kartu teratas: sisa anggaran BK, BT, dan BL bulan ini.")
    for i, (x, y, w, h) in enumerate(cards):
        t0 = 1.3 + i * 0.9
        sc.move(t0 - 0.45, x + w * 0.55, y + h * 0.55, 0.5)
        sc.show(t0, f"#ringkasan-h{i}", 0.2)
        sc.hide(t0 + 0.8, f"#ringkasan-h{i}", 0.2)
    sc.cam(4.2, (888, 500), 1.25, d=1.1)
    sc.cap(4.4, "Grafik tren enam bulan dan porsi tiap kategori.")
    sc.move(4.6, 700, 520, 0.7)
    sc.show(5.0, "#ringkasan-h3", 0.25)
    sc.move(5.4, 930, 470, 1.0)
    sc.hide(6.3, "#ringkasan-h3", 0.2)
    sc.move(6.4, 1100, 520, 0.5)
    sc.show(6.5, "#ringkasan-h4", 0.25)
    sc.hide(7.5, "#ringkasan-h4", 0.2)
    sc.cam(7.6, (1274, 810), 1.55, d=1.1)
    sc.cap(7.8, "Kartu insight merangkum perubahan bulan ini.")
    sc.move(7.8, 1250, 780, 0.8)
    sc.show(8.4, "#ringkasan-h5", 0.25)
    sc.hide(9.9, "#ringkasan-h5", 0.2)
    sc.cam(10.0, HOME, 1.0, d=1.1)
    sc.cap(10.2, "Untuk memperbarui saldo, buka menu Impor data.")
    t = sc.move(10.6, 120, 372, 1.0)
    sc.show(t - 0.1, "#ringkasan-nav", 0.15)
    sc.click(t + 0.3)
    return sc


def unggah():
    sc = Scene("unggah", 13.4, 3, "Unggah berkas EFS")
    img = "unggah.png"
    sc.page("main", img)
    # selects + date start empty
    sc.cover("kat", 296, 388, 200, 40, "main", img, inner=f'<div class="txt15" style="position:absolute;left:8px;top:11px"><span id="unggah-kat-ph" class="ph">Pilih kategori</span><span id="unggah-kat-v" style="display:none">BK</span></div>')
    sc.cover("per", 552, 388, 212, 40, "main", img, inner=f'<div class="txt15" style="position:absolute;left:8px;top:11px"><span id="unggah-per-ph" class="ph">Pilih periode</span><span id="unggah-per-v" style="display:none">November 2026</span></div>')
    sc.cover("tgl", 850, 388, 208, 40, "main", img, inner='<div class="txt15 ph" style="position:absolute;left:6px;top:11px">Otomatis dari periode</div>')
    sc.add('<div id="unggah-f1" class="focus" style="left:288px;top:384px;width:244px;height:48px"></div>', "main")
    sc.add('<div id="unggah-f2" class="focus" style="left:544px;top:384px;width:254px;height:48px"></div>', "main")
    sc.add(f'<div id="unggah-m1" class="menu" style="left:290px;top:436px;width:300px">'
           f'<div class="item" id="unggah-m1a"><b>BK</b><i>Beban Kantor</i></div><div class="item"><b>BT</b><i>Beban Telekomunikasi</i></div><div class="item"><b>BL</b><i>Kategori BL</i></div></div>', "main")
    sc.add(f'<div id="unggah-m2" class="menu" style="left:546px;top:436px;width:250px">'
           f'<div class="item">Oktober 2026</div><div class="item" id="unggah-m2a">November 2026</div><div class="item">Desember 2026</div></div>', "main")
    # dropzone state, upload row and status
    sc.add('<div id="unggah-dz" class="ov" style="left:290px;top:464px;width:772px;height:230px;border-radius:16px;border:2px dashed #0C6F7D;background:rgba(12,111,125,0.06);opacity:0"></div>', "main")
    row = ('<div class="ov" style="left:4px;top:4px;width:772px;height:92px;border-radius:14px;background:#FFFFFF;border:1px solid #E5EBEE">'
           '<div class="ov" style="left:18px;top:22px;width:46px;height:46px;border-radius:12px;background:#FFE8D3"><svg viewBox="0 0 16 22" style="position:absolute;left:15px;top:12px;width:16px;height:22px"><path d="M2 1h8l5 5v15H2z M10 1v5h5" fill="none" stroke="#B25407" stroke-width="1.6" stroke-linejoin="round"/></svg></div>'
           '<div class="ov" style="left:80px;top:20px;font-size:16px;font-weight:700;color:#101B29">efs-bk-november.tsv</div>'
           '<div class="ov" style="left:80px;top:44px;font-size:14px;font-weight:500;color:#3D5362">24 baris · 3,0 KB · UTF-16LE</div>'
           '<div class="ov" style="left:80px;top:70px;width:560px;height:6px;border-radius:3px;background:#E5EEF1"><div id="unggah-bar" style="width:560px;height:6px;border-radius:3px;background:#0C6F7D;transform-origin:0 0"></div></div>'
           '<div id="unggah-pct" class="ov" style="left:656px;top:62px;font-size:14px;font-weight:700;color:#0C6F7D">0%</div></div>'
           '<div id="unggah-st1" class="ov" style="left:4px;top:118px;font-size:14px;font-weight:500;color:#3D5362;white-space:nowrap">Mengunggah dan membaca berkas…</div>'
           '<div id="unggah-st2" class="ov" style="left:4px;top:118px;font-size:14px;font-weight:700;color:#176B33;white-space:nowrap;opacity:0">✓ Berkas terbaca: 24 baris siap divalidasi</div>')
    sc.cover("row", 286, 710, 780, 140, "main", img, inner=f'<div id="unggah-rowin" style="position:absolute;inset:0;opacity:0">{row}</div>')
    sc.cover("next", 1308, 920, 180, 40, "main", bg="#BFD3D8", r=12,
             inner='<div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;color:#fff;font-size:15px;font-weight:600">Lanjut ke validasi</div>')
    # dragged file chip (top layer)
    sc.add('<div id="unggah-file" class="ov" style="left:0;top:0;width:250px;height:58px;border-radius:12px;background:#FFFFFF;border:1px solid #DCE5E9;box-shadow:0 18px 40px rgba(8,30,36,0.25);display:flex;align-items:center;gap:12px;padding:0 14px;opacity:0;z-index:40">'
           '<div style="width:34px;height:34px;border-radius:9px;background:#FFE8D3"></div><div style="font-size:15px;font-weight:700;color:#101B29">efs-bk-november.tsv</div></div>')
    sc.page("next", "validasi.png", t=12.9, fade=0.25)

    sc.cam(0.4, (676, 420), 1.5, d=1.2)
    sc.cursor_in(0.5, 760, 560)
    sc.cap(0.6, "Pilih kategori anggaran yang akan diperbarui: BK.")
    t = sc.move(0.8, 470, 408, 0.7)
    sc.click(t)
    sc.show(t, "#unggah-f1", 0.12)
    sc.show(t + 0.05, "#unggah-m1", 0.2, {"opacity": 0, "scaleY": 0.9}, {"opacity": 1, "scaleY": 1})
    t = sc.move(t + 0.45, 340, 457, 0.45)
    sc.raw(f'tl.set("#unggah-m1a", {js({"backgroundColor": "#E8F4F6"})}, {t - 0.1});')
    sc.click(t + 0.1)
    sc.hide(t + 0.15, "#unggah-m1", 0.15)
    sc.hide(t + 0.15, "#unggah-f1", 0.15)
    sc.raw(f'tl.set("#unggah-kat-ph", {js({"display": "none"})}, {t + 0.12});')
    sc.raw(f'tl.set("#unggah-kat-v", {js({"display": "inline"})}, {t + 0.12});')
    sc.cap(2.8, "Pilih periode. Tanggal efektif terisi otomatis.")
    t = sc.move(2.8, 730, 408, 0.55)
    sc.click(t)
    sc.show(t, "#unggah-f2", 0.12)
    sc.show(t + 0.05, "#unggah-m2", 0.2, {"opacity": 0, "scaleY": 0.9}, {"opacity": 1, "scaleY": 1})
    t = sc.move(t + 0.45, 640, 501, 0.4)
    sc.raw(f'tl.set("#unggah-m2a", {js({"backgroundColor": "#E8F4F6"})}, {t - 0.1});')
    sc.click(t + 0.1)
    sc.hide(t + 0.15, "#unggah-m2", 0.15)
    sc.hide(t + 0.15, "#unggah-f2", 0.15)
    sc.raw(f'tl.set("#unggah-per-ph", {js({"display": "none"})}, {t + 0.12});')
    sc.raw(f'tl.set("#unggah-per-v", {js({"display": "inline"})}, {t + 0.12});')
    sc.hide(t + 0.3, "#unggah-tgl", 0.3)
    # drag the file in
    sc.cam(4.9, (700, 600), 1.3, d=1.0)
    sc.cap(5.0, "Seret berkas TSV ekspor EFS.")
    sc.raw(f'tl.set("#unggah-file", {js({"x": 1150, "y": 560})}, 0);')
    sc.show(5.3, "#unggah-file", 0.25)
    t = sc.move(5.0, 1180, 590, 0.5)
    sc.click(5.6, sound=False)
    sc.raw(f'tl.to("#unggah-file", {js({"x": 560, "y": 552, "rotation": -3, "duration": 1.0, "ease": "power2.inOut"})}, 5.75);')
    sc.move(5.75, 590, 582, 1.0)
    sc.show(6.3, "#unggah-dz", 0.2)
    sc.raw(f'tl.to("#unggah-file", {js({"scale": 0.6, "opacity": 0, "duration": 0.25, "ease": "power2.in"})}, 6.85);')
    sc.sound(6.85, "pop", 0.6)
    sc.hide(7.0, "#unggah-dz", 0.25)
    sc.cam(7.0, (676, 740), 1.4, d=0.9)
    sc.show(7.05, "#unggah-rowin", 0.25, {"opacity": 0, "y": 10}, {"opacity": 1, "y": 0})
    sc.cap(7.2, "Tunggu sampai unggahan selesai dan berkas terbaca.")
    sc.raw(f'tl.fromTo("#unggah-bar", {js({"scaleX": 0})}, {js({"scaleX": 1, "duration": 2.0, "ease": "power1.inOut", "immediateRender": False})}, 7.3);')
    sc.raw(f'const unggahPct = {{v:0}}; tl.fromTo(unggahPct, {{v:0}}, {{v:100, duration:2.0, ease:"power1.inOut", immediateRender:false, onUpdate:() => {{ document.querySelector("#unggah-pct").textContent = Math.round(unggahPct.v) + "%"; }}}}, 7.3);')
    sc.raw('tl.set("#unggah-pct", {textContent:"0%"}, 0);')
    sc.hide(9.35, "#unggah-st1", 0.15)
    sc.show(9.4, "#unggah-st2", 0.25, {"opacity": 0, "x": -8}, {"opacity": 1, "x": 0})
    sc.sound(9.4, "pop", 0.6)
    sc.hide(9.5, "#unggah-next", 0.3)
    sc.cam(9.9, (1150, 880), 1.35, d=1.0)
    sc.cap(10.0, "Klik Lanjut ke validasi.")
    t = sc.move(10.2, 1398, 942, 0.9)
    sc.click(t + 0.15)
    sc.cam(11.8, HOME, 1.0, d=1.0)
    sc.hide(11.8, "#unggah-cur", 0.3)
    return sc


def validasi():
    sc = Scene("validasi", 11.0, 4, "Periksa validasi")
    img = "validasi.png"
    sc.page("main", img)
    counters = [("baca", 286, 24, INK), ("valid", 602, 23, "#176B33"), ("warn", 918, 1, "#8A4B08")]
    for eid, x, val, col in counters:
        sc.cover(eid, x, 306, 60, 40, "main", img, inner=f'<div id="validasi-{eid}-n" style="position:absolute;left:0;top:2px;font-size:30px;font-weight:700;color:{col}">0</div>')
    sc.cover("note", 262, 372, 1250, 76, "main", img)
    sc.cover("rows", 267, 503, 1240, 354, "main", img, style="transform-origin:50% 100%")
    sc.add('<div id="validasi-scan" class="ov" style="left:267px;top:503px;width:1240px;height:3px;background:#0C6F7D;box-shadow:0 0 12px rgba(12,111,125,0.6);opacity:0"></div>', "main")
    sc.add('<div id="validasi-hlrow" class="hl" style="left:262px;top:748px;width:1250px;height:58px"></div>', "main")
    sc.cover("next", 1306, 920, 182, 40, "main", bg="#BFD3D8", r=12,
             inner='<div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;color:#fff;font-size:15px;font-weight:600">Memvalidasi…</div>')
    sc.page("next", "tinjau.png", t=10.5, fade=0.25)

    sc.cam(0.3, (888, 520), 1.2, d=1.1)
    sc.cap(0.5, "Serap memeriksa setiap baris: format, kolom, dan kode rekap.")
    sc.show(0.9, "#validasi-scan", 0.15)
    sc.raw(f'tl.to("#validasi-rows", {js({"scaleY": 0, "duration": 2.6, "ease": "none"})}, 0.9);')
    sc.raw(f'tl.to("#validasi-scan", {js({"y": 354, "duration": 2.6, "ease": "none"})}, 0.9);')
    sc.hide(3.5, "#validasi-scan", 0.2)
    for eid, x, val, col in counters:
        sc.raw(f'const vc_{eid} = {{v:0}}; tl.fromTo(vc_{eid}, {{v:0}}, {{v:{val}, duration:2.6, ease:"none", immediateRender:false, onUpdate:() => {{ document.querySelector("#validasi-{eid}-n").textContent = Math.round(vc_{eid}.v); }}}}, 0.9);')
        sc.raw(f'tl.set("#validasi-{eid}-n", {{textContent:"0"}}, 0);')
    sc.cam(3.7, (888, 470), 1.35, d=1.0)
    sc.hide(3.9, "#validasi-note", 0.3)
    sc.sound(3.9, "pop", 0.6)
    sc.cap(4.0, "Satu peringatan: saldo induk 01 berbeda dari jumlah rinciannya.")
    sc.show(4.6, "#validasi-hlrow", 0.25)
    sc.cam(4.8, (888, 640), 1.35, d=1.0)
    sc.hide(7.0, "#validasi-hlrow", 0.2)
    sc.hide(6.9, "#validasi-next", 0.3)
    sc.cam(7.1, (1150, 880), 1.35, d=1.0)
    sc.cap(7.2, "Tidak ada galat. Klik Lanjut ke tinjauan.")
    sc.cursor_in(7.4, 1100, 780)
    t = sc.move(7.5, 1397, 942, 0.9)
    sc.click(t + 0.15)
    sc.cam(9.4, HOME, 1.0, d=1.0)
    sc.hide(9.4, "#validasi-cur", 0.3)
    return sc


def tinjau():
    sc = Scene("tinjau", 12.2, 5, "Tinjau dan terbitkan")
    img = "tinjau.png"
    sc.page("main", img)
    sc.cover("cb", 305, 712, 24, 24, "main", bg="#FFFFFF", r=6, style="border:1.5px solid #9FB3BB")
    sc.add('<div id="tinjau-cbpop" class="ov" style="left:301px;top:708px;width:32px;height:32px;border-radius:9px;border:2px solid #0C6F7D;opacity:0"></div>', "main")
    sc.cover("pub", 1328, 920, 160, 40, "main", bg="#F7CFA6", r=12,
             inner='<div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;color:#fff;font-size:15px;font-weight:600">Terbitkan v02</div>')
    sc.add(f'<div id="tinjau-busy" class="ov" style="left:1328px;top:920px;width:160px;height:40px;border-radius:12px;background:#D96E05;opacity:0;display:flex;align-items:center;justify-content:center;color:#fff;font-size:15px;font-weight:600"><span class="spin" id="tinjau-spin"></span>Menerbitkan…</div>', "main")
    sc.add('<div id="tinjau-toast" class="ov" style="left:1130px;top:80px;width:380px;height:84px;border-radius:16px;background:#FFFFFF;border:1px solid #DCE5E9;box-shadow:0 22px 50px rgba(8,30,36,0.22);opacity:0;z-index:45">'
           '<div class="ov" style="left:18px;top:22px;width:40px;height:40px;border-radius:20px;background:#E6F4E9"><svg viewBox="0 0 16 12" style="position:absolute;left:12px;top:14px;width:16px;height:12px"><path d="M1 6l4.5 4.5L15 1" fill="none" stroke="#176B33" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></div>'
           '<div class="ov" style="left:74px;top:18px;font-size:17px;font-weight:700;color:#101B29;white-space:nowrap">v02 BK November 2026 terbit</div>'
           '<div class="ov" style="left:74px;top:46px;font-size:14px;font-weight:500;color:#3D5362;white-space:nowrap">v01 tetap tersimpan di Riwayat.</div></div>')
    sc.page("next", "riwayat.png", t=11.7, fade=0.25)

    sc.cam(0.3, (1195, 393), 1.55, d=1.2)
    sc.cap(0.5, "Bandingkan saldo induk dengan jumlah rinciannya. Selisihnya −Rp 10 juta.")
    sc.cam(3.6, (820, 700), 1.3, d=1.0)
    sc.cap(3.8, "Centang pernyataan bahwa selisih sudah Anda periksa.")
    sc.cursor_in(4.0, 700, 820)
    t = sc.move(4.0, 318, 726, 0.8)
    sc.click(t + 0.1)
    sc.hide(t + 0.12, "#tinjau-cb", 0.12)
    sc.show(t + 0.12, "#tinjau-cbpop", 0.12, {"opacity": 0.9, "scale": 0.7}, {"opacity": 0, "scale": 1.4})
    sc.hide(t + 0.35, "#tinjau-pub", 0.3)
    sc.cam(6.0, (1180, 900), 1.4, d=1.0)
    sc.cap(6.2, "Tombol Terbitkan kini aktif. Klik untuk menerbitkan versi baru.")
    t = sc.move(6.3, 1408, 942, 0.9)
    sc.click(t + 0.1)
    sc.show(t + 0.15, "#tinjau-busy", 0.12)
    sc.raw(f'tl.fromTo("#tinjau-spin", {js({"rotation": 0})}, {js({"rotation": 540, "duration": 1.2, "ease": "none", "immediateRender": False})}, {t + 0.15});')
    sc.cam(8.2, (1150, 340), 1.25, d=1.0)
    sc.show(8.9, "#tinjau-toast", 0.35, {"opacity": 0, "y": -16}, {"opacity": 1, "y": 0})
    sc.sound(8.9, "success", 2.0)
    sc.cap(8.9, "Selesai. Versi baru langsung aktif, versi lama tetap tersimpan.")
    sc.hide(8.4, "#tinjau-cur", 0.3)
    sc.cam(10.6, HOME, 1.0, d=1.0)
    return sc


def riwayat():
    sc = Scene("riwayat", 11.4, 6, "Kelola riwayat versi")
    img = "riwayat.png"
    sc.page("main", img)
    for i in range(4):
        sc.add(f'<div id="riwayat-row{i}" class="ov" style="left:267px;top:{283 + i * 56}px;width:1240px;height:54px;background:rgba(12,111,125,0.07);opacity:0"></div>', "main")
    sc.add('<div id="riwayat-tip" class="ov" style="left:1382px;top:256px;padding:7px 12px;border-radius:8px;background:#101B29;color:#fff;font-size:13px;font-weight:600;white-space:nowrap;opacity:0">Hapus draf</div>', "main")
    sc.page("dlg", "hapus.png", t=5.4, fade=0.2)
    sc.add('<div id="riwayat-batal" class="ov" style="left:740px;top:630px;width:100px;height:40px;border-radius:12px;background:rgba(16,27,41,0.06);opacity:0"></div>', "dlg")
    sc.page("next", "data.png", t=10.9, fade=0.25)

    sc.cam(0.3, (888, 420), 1.25, d=1.1)
    sc.cap(0.5, "Semua versi saldo tercatat di Riwayat, lengkap dengan statusnya.")
    sc.cursor_in(0.8, 900, 560)
    for i in range(4):
        t0 = 1.0 + i * 0.5
        sc.move(t0, 760, 310 + i * 56, 0.4)
        sc.show(t0 + 0.2, f"#riwayat-row{i}", 0.12)
        sc.hide(t0 + 0.6, f"#riwayat-row{i}", 0.12)
    sc.cam(3.4, (1150, 330), 1.6, d=1.0)
    sc.cap(3.5, "Draf tak terpakai bisa dihapus.")
    t = sc.move(3.6, 1434, 312, 0.9)
    sc.show(t, "#riwayat-row0", 0.15)
    sc.show(t + 0.1, "#riwayat-tip", 0.2, {"opacity": 0, "y": 6}, {"opacity": 1, "y": 0})
    sc.click(t + 0.6)
    sc.hide(t + 0.65, "#riwayat-tip", 0.1)
    sc.cam(5.3, (768, 492), 1.3, d=0.9)
    sc.sound(5.4, "pop", 0.6)
    sc.cap(5.6, "Serap selalu meminta konfirmasi. Hapus draf, atau Batal untuk kembali.")
    sc.drift(6.2, 3.0)
    sc.move(5.9, 915, 650, 0.8)
    t = sc.move(7.4, 790, 650, 0.6)
    sc.show(t, "#riwayat-batal", 0.12)
    sc.click(t + 0.3)
    sc.raw('tl.set("#riwayat-pg-main", {opacity:1}, 9.2);')
    sc.hide(9.2, "#riwayat-pg-dlg", 0.2)
    sc.cam(9.3, HOME, 1.0, d=1.0)
    sc.cap(9.4, "Lalu buka Data saldo.")
    t = sc.move(9.5, 120, 276, 1.0)
    sc.click(t + 0.2)
    return sc


def akun():
    sc = Scene("akun", 15.6, 7, "Telusuri akun")
    img = "data.png"
    sc.page("main", img)
    field_cover(sc, "q", 815, 102, 262, 36, "main", img, "01.001", "Cari kode atau nama akun")
    sc.add('<div id="akun-f" class="focus" style="left:778px;top:98px;width:304px;height:44px"></div>', "main")
    sc.cover("rows", 267, 335, 1240, 470, "main", img)
    sc.raw('tl.set("#akun-rows", {opacity:0}, 0);')
    sc.add('<div id="akun-r1" class="ov" style="left:267px;top:283px;width:1240px;height:50px;background:rgba(12,111,125,0.07);opacity:0"></div>', "main")
    sc.page("d", "detail.png", t=4.5, fade=0.25)
    sc.page("bt", "detail-bt.png", t=10.3, fade=0.3)
    sc.page("bl", "detail-bl.png", t=12.6, fade=0.3)
    sc.add('<div id="akun-hk" class="hl" style="left:1099px;top:183px;width:412px;height:336px"></div>', "d")

    sc.cam(0.3, (930, 230), 1.5, d=1.1)
    sc.cap(0.5, "Ketik kode akun di kolom pencarian.")
    sc.cursor_in(0.6, 1100, 300)
    t = sc.move(0.7, 940, 122, 0.7)
    sc.click(t)
    sc.show(t, "#akun-f", 0.12)
    t2 = sc.type(t + 0.2, "q", "01.001", cps=10)
    sc.caret(t + 0.05, 2.6, "q")
    sc.show(t2 + 0.1, "#akun-rows", 0.3)
    sc.cap(2.6, "Tabel langsung tersaring. Klik akunnya.")
    sc.cam(2.6, (760, 330), 1.4, d=0.9)
    t = sc.move(2.8, 450, 309, 0.8)
    sc.show(t - 0.2, "#akun-r1", 0.12)
    sc.click(t + 0.2)
    sc.cam(4.4, HOME, 1.0, d=0.6)
    sc.hide(4.4, "#akun-cur", 0.2)
    sc.cam(5.1, (1305, 351), 1.5, d=1.1)
    sc.cap(5.1, "Detail akun: saldo tersedia, tren, dan sumber saldonya.")
    sc.show(6.0, "#akun-hk", 0.25)
    sc.hide(7.4, "#akun-hk", 0.2)
    sc.cam(7.5, (900, 700), 1.2, d=1.1)
    sc.cap(7.7, "Di bawahnya: komponen EFS dan riwayat.")
    sc.cam(10.1, (700, 300), 1.3, d=0.9)
    sc.sound(10.2, "whoosh", 1.2)
    sc.cap(10.3, "Akun BT dan BL memakai susunan yang sama.")
    sc.drift(11.0, 3.2)
    sc.sound(12.5, "whoosh2", 1.2)
    sc.cam(14.3, HOME, 1.0, d=1.0)
    return sc


def outro_html():
    return '''<template>
  <style>
    #root { position:absolute; inset:0; overflow:hidden; background:linear-gradient(160deg,#00262C 0%,#003841 50%,#0E7281 100%); font-family:Inter, sans-serif; }
    #root .logo { position:absolute; left:192px; top:220px; width:220px; height:66px; }
    #root .candi { position:absolute; left:0; bottom:0; width:1920px; height:400px; object-fit:cover; object-position:center bottom; }
    #root .title { position:absolute; left:192px; top:320px; color:#FFFFFF; font-size:100px; font-weight:900; letter-spacing:-0.02em; line-height:1.04; }
    #root .sub { position:absolute; left:196px; top:560px; color:#D6EEF2; font-size:36px; font-weight:400; }
  </style>
  <div id="root" data-composition-id="outro" data-width="1920" data-height="1080">
    <img id="outro-candi" class="candi" src="assets/1ffd7a90.png" alt="">
    <img id="outro-logo" class="logo" src="assets/bni-putih.svg" alt="BNI">
    <div id="outro-title" class="title">Sisa anggaran terbaru,<br>terlacak di setiap versi.</div>
    <div id="outro-sub" class="sub">Serap · Pantau sisa anggaran BK, BT, dan BL</div>
  </div>
  <script>
    const tl = gsap.timeline({ paused: true });
    tl.fromTo("#outro-candi", {opacity:0.95, y:80}, {opacity:0.95, y:0, duration:1.4, ease:"power2.out"}, 0);
    tl.fromTo("#outro-logo", {opacity:0, y:-14}, {opacity:1, y:0, duration:0.5, ease:"power3.out"}, 0.2);
    tl.fromTo("#outro-title", {opacity:0, y:30}, {opacity:1, y:0, duration:0.7, ease:"power3.out"}, 0.4);
    tl.fromTo("#outro-sub", {opacity:0, y:18}, {opacity:1, y:0, duration:0.5, ease:"power3.out"}, 0.9);
    tl.to("#outro-candi", {scale:1.05, duration:4.2, ease:"none"}, 1.4);
    tl.to("#outro-title", {x:-10, duration:4.0, ease:"none"}, 1.1);
    window.__timelines["outro"] = tl;
  </script>
</template>
'''


# sound files: kind -> list of (path, media_start) takes
SFX = {
    "click": [(".media/audio/sfx/sfx_001.mp3", 0.0)],
    "type": [(".media/audio/sfx/sfx_002.mp3", 0.0)],
    "pop": [(".media/audio/sfx/sfx_004.mp3", 0.0)],
    "success": [(".media/audio/sfx/sfx_005.mp3", 0.0)],
    "whoosh": [(".media/audio/sfx/sfx_003.mp3", 3.6)],
    "whoosh2": [(".media/audio/sfx/sfx_003.mp3", 3.9)],
}
VOL = {"click": 0.55, "type": 0.45, "pop": 0.35, "success": 0.4, "whoosh": 0.35, "whoosh2": 0.3}
INTRO_SFX = [(1.40, "whoosh", 1.4), (2.03, "pop", 0.6), (4.40, "whoosh2", 1.6)]
MUSIC = ROOT / "assets" / "music.mp3"


def main():
    comp = ROOT / "compositions"
    scenes = [login(), ringkasan(), unggah(), validasi(), tinjau(), riwayat(), akun()]
    plan = [("intro-laptop", 7.0, [(t, k, d) for t, k, d in INTRO_SFX])]
    for sc in scenes:
        (comp / f"{sc.sid}.html").write_text(sc.html(), encoding="utf-8")
        plan.append((sc.sid, sc.dur, sc.sfx))
    (comp / "outro.html").write_text(outro_html(), encoding="utf-8")
    plan.append(("outro", 5.0, [(0.0, "whoosh2", 1.4)]))
    t, hosts, audio = 0.0, [], []
    n = 0
    for sid, dur, sfx in plan:
        hosts.append(f'      <div id="{sid}" data-composition-id="{sid}" data-composition-src="compositions/{sid}.html" data-start="{t:.2f}" data-duration="{dur}" data-track-index="1" data-track-kind="graphics" data-width="1920" data-height="1080"></div>')
        for st, kind, d in sfx:
            path, ms = SFX[kind][n % len(SFX[kind])]
            lane = 3 + n % 3
            ms_attr = f' data-media-start="{ms}"' if ms else ""
            audio.append(f'      <audio id="sfx{n}" class="clip" src="{path}" data-start="{t + st:.2f}" data-duration="{d}"{ms_attr} data-track-index="{lane}" data-volume="{VOL[kind]}"></audio>')
            n += 1
        t += dur
    if MUSIC.exists():
        audio.append(f'      <audio id="bgm" class="clip" src="assets/music.mp3" data-start="0" data-duration="{t:.2f}" data-track-index="2" data-volume="0.32" data-fade-in="1.5" data-fade-out="2.5"></audio>')
    (ROOT / "index.html").write_text(f'''<!doctype html>
<html lang="id">
  <head><meta charset="utf-8"><script src="https://cdn.jsdelivr.net/npm/gsap@3/dist/gsap.min.js"></script><title>Serap — tutorial pemakaian</title></head>
  <body>
    <div id="root" data-composition-id="main" data-start="0" data-duration="{t:.2f}" data-width="1920" data-height="1080">
{chr(10).join(hosts)}
{chr(10).join(audio)}
    </div>
    <script>
      window.__timelines["main"] = gsap.timeline({{ paused: true }});
    </script>
  </body>
</html>
''', encoding="utf-8")
    print(json.dumps({"duration": round(t, 2), "scenes": [p[0] for p in plan], "sfx": n, "music": MUSIC.exists()}))


if __name__ == "__main__":
    main()
