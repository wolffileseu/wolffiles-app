<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="robots" content="index, follow">
<title>WolfDOS {{ $version }} — the Wolffiles command line</title>
<meta name="description" content="A DOS-style command line for the Wolffiles archive, the live server tracker and the player rankings.">
<style>
:root{
  --c0:#000000; --c1:#0000aa; --c2:#00aa00; --c3:#00aaaa;
  --c4:#aa0000; --c5:#aa00aa; --c6:#aa5500; --c7:#aaaaaa;
  --c8:#555555; --c9:#5555ff; --cA:#55ff55; --cB:#55ffff;
  --cC:#ff5555; --cD:#ff55ff; --cE:#ffff55; --cF:#ffffff;
  --mono: ui-monospace,"Cascadia Mono","Consolas","SF Mono","Menlo","DejaVu Sans Mono","Liberation Mono",monospace;
}
*{box-sizing:border-box}
html,body{height:100%}
body{margin:0;background:#050505;color:var(--c7);font-family:var(--mono);
  font-size:15px;line-height:1.32;overflow:hidden;-webkit-text-size-adjust:100%}
#bezel{position:fixed;inset:0;padding:14px;display:flex;flex-direction:column;
  background:radial-gradient(ellipse at 50% 40%,#131313 0%,#050505 70%)}
#screen{position:relative;flex:1;min-height:0;background:var(--c0);border:1px solid #1c1c1c;
  border-radius:3px;overflow:hidden;display:flex;flex-direction:column;
  box-shadow:0 0 0 1px #000,0 0 40px rgba(120,160,120,.06) inset}
#out{flex:1;min-height:0;overflow-y:auto;overflow-x:auto;padding:10px 12px 4px;
  white-space:pre-wrap;word-break:break-word;scrollbar-width:thin;scrollbar-color:#333 #000}
#out::-webkit-scrollbar{width:8px;height:8px}
#out::-webkit-scrollbar-thumb{background:#2a2a2a}
#out::-webkit-scrollbar-track{background:#000}
#inputline{display:flex;align-items:flex-start;padding:0 12px 10px}
#ps1{color:var(--c7);white-space:pre;flex:none}
#field{position:relative;flex:1;min-width:0}
#cmd{position:absolute;inset:0;width:100%;height:100%;background:transparent;border:0;
  outline:0;padding:0;margin:0;font:inherit;color:transparent;caret-color:transparent}
#echo{white-space:pre-wrap;word-break:break-word;color:var(--cF);min-height:1.32em}
.cur{background:var(--c7);color:var(--c0)}
@keyframes blink{0%,49%{opacity:1}50%,100%{opacity:0}}
.cur.on{animation:blink 1.06s steps(1,end) infinite}
#status{flex:none;display:flex;justify-content:space-between;gap:12px;background:var(--c7);
  color:var(--c0);padding:1px 12px;font-size:13px}
#status b{font-weight:400;background:var(--c0);color:var(--c7);padding:0 4px}
#scan,#glare{position:absolute;inset:0;pointer-events:none}
#scan{background:repeating-linear-gradient(to bottom,rgba(0,0,0,.34) 0 1px,rgba(0,0,0,0) 1px 3px);opacity:.75}
#glare{background:radial-gradient(ellipse at 50% 0%,rgba(190,220,255,.045),transparent 55%),
  radial-gradient(ellipse at 50% 50%,transparent 55%,rgba(0,0,0,.55) 100%)}
.crt-off #scan,.crt-off #glare{display:none}
#screen:not(.crt-off) #out,#screen:not(.crt-off) #inputline{text-shadow:0 0 4px rgba(200,255,200,.16)}
.k{color:var(--c0)}.b{color:var(--c1)}.g{color:var(--c2)}.c{color:var(--c3)}
.r{color:var(--c4)}.m{color:var(--c5)}.n{color:var(--c6)}.a{color:var(--c7)}
.d{color:var(--c8)}.B{color:var(--c9)}.G{color:var(--cA)}.C{color:var(--cB)}
.R{color:var(--cC)}.M{color:var(--cD)}.Y{color:var(--cE)}.W{color:var(--cF)}
a{color:var(--cB);text-underline-offset:2px}
a:focus-visible,#cmd:focus-visible{outline:2px solid var(--cE);outline-offset:1px}
.panel{background:var(--c1);color:var(--c7);display:inline-block;padding:0 1px;margin:2px 0;max-width:100%}
.panel .hd{color:var(--cE)}
.panel .sel{background:var(--c7);color:var(--c1)}
.art{line-height:1;letter-spacing:0;font-size:11px;display:block}
.logo{line-height:1;letter-spacing:0;display:block}
@media (max-width:640px){.art{font-size:7px}}

/* ---- MS-DOS Editor overlay ---- */
#edit{position:absolute;inset:0;background:var(--c1);display:none;flex-direction:column;z-index:20}
#edit.on{display:flex}
#edmenu{background:var(--c7);color:var(--c0);padding:0 8px;flex:none;display:flex;gap:14px}
#edmenu span u{text-decoration:none;color:var(--c4)}
#edtitle{text-align:center;color:var(--cE);flex:none;padding:1px 0}
#edwrap{flex:1;min-height:0;margin:0 8px 0;border:1px solid var(--c7);display:flex}
#edarea{flex:1;background:var(--c1);color:var(--c7);border:0;outline:0;resize:none;
  font:inherit;padding:4px 6px;caret-color:var(--c7)}
#edstat{background:var(--c7);color:var(--c0);padding:1px 8px;flex:none;display:flex;
  justify-content:space-between;font-size:13px}
</style>
</head>
<body>
<div id="bezel">
  <div id="screen">
    <div id="out" role="log" aria-live="polite"></div>
    <div id="inputline" hidden>
      <span id="ps1"></span>
      <span id="field"><span id="echo"></span><input id="cmd" autocomplete="off"
        autocapitalize="off" autocorrect="off" spellcheck="false" aria-label="Command line"></span>
    </div>
    <div id="status">
      <span><b>F1</b> help <b>TAB</b> complete <b>&uarr;&darr;</b> history <b>ESC</b> clear line</span>
      <span id="clock">--:--</span>
    </div>

    <div id="edit" aria-hidden="true">
      <div id="edmenu"><span><u>F</u>ile</span><span><u>E</u>dit</span><span><u>S</u>earch</span><span><u>O</u>ptions</span></div>
      <div id="edtitle">─────────────── <span id="edname">UNTITLED</span> ───────────────</div>
      <div id="edwrap"><textarea id="edarea" spellcheck="false" aria-label="Editor"></textarea></div>
      <div id="edstat"><span><b>F2</b> Save &nbsp; <b>ESC</b> Exit</span><span id="edpos">Ln 1  Col 1</span></div>
    </div>

    <div id="scan"></div><div id="glare"></div>
  </div>
</div>

<script>
"use strict";
/* ==================================================================
   WolfDOS {{ $version }} — console.wolffiles.eu

   Presentation only. Every command that needs data is executed by the
   Laravel command registry; the browser just draws the result.
   Local commands below are the ones that would be pointless to send
   over the wire: screen control, the editor, the BASIC toy, block art.
   ================================================================== */
const CFG = {
  exec:     @json(route('console.exec')),
  csrf:     document.querySelector('meta[name=csrf-token]').content,
  prompt:   @json($prompt),
  commands: @json($commands),
  version:  @json($version),
  boot:     @json($boot),
  machine:  @json($machine),
  stats:    @json($stats)
};

const out=document.getElementById("out"), line=document.getElementById("inputline"),
      ps1=document.getElementById("ps1"), cmd=document.getElementById("cmd"),
      echo=document.getElementById("echo"), screenEl=document.getElementById("screen"),
      edit=document.getElementById("edit"), edarea=document.getElementById("edarea"),
      edname=document.getElementById("edname"), edpos=document.getElementById("edpos");

const esc=s=>String(s).replace(/[&<>"]/g,c=>({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;"}[c]));
const pad=(s,n)=>(s+"").padEnd(n).slice(0,n);
const lpad=(s,n)=>(s+"").padStart(n);
const num=n=>n.toLocaleString("en-US");
const rnd=(a,b)=>a+Math.random()*(b-a);
const reduce=()=>matchMedia("(prefers-reduced-motion: reduce)").matches;

let LOG=[];
function print(html=""){
  const d=document.createElement("div");
  d.innerHTML = html===""?"&nbsp;":html;
  out.appendChild(d); out.scrollTop=out.scrollHeight;
  LOG.push(d.textContent);
  return d;
}
const perr=t=>print(`<span class="R">${esc(t)}</span>`);
const pwarn=t=>print(`<span class="Y">${esc(t)}</span>`);

const state={user:CFG.boot.user||null,admin:!!CFG.boot.admin,hist:[],hi:0,stash:"",
             mode:"shell",alias:{},basic:{},scratch:"REM Scratch buffer\nREM F2 saves, ESC closes.\n"};

function progress(label,done,ms=900){
  const el=print(`${esc(label)} <span class="d">[${"░".repeat(24)}]</span>   0%`);
  if(reduce()){el.innerHTML=`${esc(label)} <span class="G">[${"█".repeat(24)}]</span> 100%`;done();return;}
  let p=0;
  const t=setInterval(()=>{p=Math.min(100,p+Math.random()*18+6);
    const f=Math.round(p/100*24);
    el.innerHTML=`${esc(label)} <span class="G">[${"█".repeat(f)}</span><span class="d">${"░".repeat(24-f)}]</span> ${lpad(Math.round(p),3)}%`;
    out.scrollTop=out.scrollHeight;
    if(p>=100){clearInterval(t);done();}},ms/8);
}

/* ================= Block art renderer (CGA dithering) ================= */
const VGA=["#000000","#0000aa","#00aa00","#00aaaa","#aa0000","#aa00aa","#aa5500","#aaaaaa",
           "#555555","#5555ff","#55ff55","#55ffff","#ff5555","#ff55ff","#ffff55","#ffffff"];
function renderArt(w,h,fn){
  let html="";
  for(let y=0;y<h;y+=2){
    let row="",lastT=-1,lastB=-1,buf="";
    for(let x=0;x<w;x++){
      const t=fn(x,y),b=fn(x,y+1);
      if(t!==lastT||b!==lastB){
        if(buf)row+=`<span style="color:${VGA[lastT]};background:${VGA[lastB]}">${buf}</span>`;
        buf="";lastT=t;lastB=b;
      }
      buf+="▀";
    }
    if(buf)row+=`<span style="color:${VGA[lastT]};background:${VGA[lastB]}">${buf}</span>`;
    html+=row+"\n";
  }
  return `<span class="art">${html}</span>`;
}
function sceneTV(seed){
  const S=seed||1;
  return renderArt(96,48,(x,y)=>{
    if(y<20){
      const g=y/20;
      if(Math.hypot(x-72,y-8)<5) return 14;
      if(Math.hypot(x-72,y-8)<8) return 6;
      return g<.3?9:(g<.6?3:11);
    }
    if(y<24){
      const m=Math.sin((x+S)*.15)*2+Math.sin(x*.07)*3;
      return (y-20)>m?8:11;
    }
    const bw=14, bi=Math.floor(x/bw);
    const bh=[30,26,34,28,32,25,31][bi%7];
    if(y>bh && x%bw>1 && x%bw<bw-2){
      const win=(x%3===0 && y%4===1);
      return win?14:6;
    }
    if(y>38) return (x+y)%7===0?2:(y>44?6:2);
    return 8;
  });
}
function sceneShot(map){
  const s=[...map].reduce((a,c)=>a+c.charCodeAt(0),0)%17;
  return renderArt(80,40,(x,y)=>{
    if(y<14){const g=y/14;return Math.hypot(x-(12+s),y-4)<4?15:(g<.4?9:(g<.75?3:11));}
    if(y<18){const m=Math.sin((x+s)*.2)*2.5;return (y-14)>m?7:11;}
    if(y<24){const w=(x*7+s*13)%23;return w<3?6:(w<6?8:7);}
    return (x+y*2+s)%9===0?2:((x*3+y)%11===0?6:2);
  });
}
function logoANSI(){
  // Only full blocks and spaces. Mixing box drawing with blocks falls apart
  // in any font where the two have different metrics. line-height must be 1,
  // otherwise the rows separate into stripes.
  const L=[
  "█   █   ███   █      ██████",
  "█   █  █   █  █      █     ",
  "█ █ █  █   █  █      █████ ",
  "█ █ █  █   █  █      █     ",
  "██ ██  █   █  █      █     ",
  "█   █   ███   █████  █     "];
  const cols=["Y","Y","W","W","a","d"];
  return `<span class="logo">`+
    L.map((l,i)=>`<span class="${cols[i]}">${esc(l)}</span>`).join("\n")+
    `</span>`;
}


/* ================= Real hardware detection ================= */
const HW={
  cores:0, arch:"", bits:"", plat:"", platVer:"", model:"", browser:"",
  gpu:"", gpuVendor:"", glVer:"", memGB:0, memExact:false, heapMB:0,
  w:0, h:0, depth:0, dpr:1, touch:false, net:"", down:0, tz:"", lang:"",
  cpuLabel:"", memKB:0, memLabel:"", quotaGB:0
};
function cleanGpu(raw){
  let g = String(raw||"").replace(/^ANGLE \(/,"").replace(/\)$/,"");
  let parts = g.split(",").map(x=>x.trim()).filter(Boolean);
  if(parts.length>1 && parts[1].toLowerCase().startsWith(parts[0].toLowerCase().split(" ")[0]))
    parts.shift();
  return (parts[0]||"")
    .replace(/\s*\(0x[0-9A-Fa-f]+\)/g,"")
    .replace(/\s*(Direct3D|D3D|OpenGL|Vulkan)\S*.*$/i,"")
    .replace(/\s*(vs|ps)_\d+_\d+.*$/i,"")
    .replace(/\((R|TM)\)|®|™/g,"")
    .replace(/\s+/g," ").trim();
}

function osLabel(){
  const maj = parseInt(HW.platVer,10) || 0;
  if(/windows/i.test(HW.plat)) return maj >= 13 ? "Windows 11" : (maj > 0 ? "Windows 10" : "Windows");
  if(/mac/i.test(HW.plat))     return maj ? "macOS "+maj : "macOS";
  if(/android/i.test(HW.plat)) return maj ? "Android "+maj : "Android";
  return HW.plat + (maj ? " "+maj : "");
}

async function detectHW(){
  HW.cores = navigator.hardwareConcurrency || 0;
  HW.plat  = (navigator.userAgentData && navigator.userAgentData.platform) || navigator.platform || "unknown";
  try{
    if(navigator.userAgentData && navigator.userAgentData.getHighEntropyValues){
      const d = await navigator.userAgentData.getHighEntropyValues(
        ["architecture","bitness","platformVersion","model","fullVersionList"]);
      HW.arch = d.architecture || ""; HW.bits = d.bitness || "";
      HW.platVer = d.platformVersion || ""; HW.model = d.model || "";
      const b = (d.fullVersionList||[]).filter(x=>!/not.a.brand/i.test(x.brand)).pop();
      if(b) HW.browser = b.brand + " " + b.version.split(".")[0];
    }
  }catch(e){}
  if(!HW.browser){
    const ua = navigator.userAgent;
    const m = ua.match(/(Firefox|Edg|OPR|Chrome|Safari)\/([\d.]+)/g);
    HW.browser = m ? m[m.length-1].replace("Edg","Edge").replace("OPR","Opera").replace("/"," ").split(".")[0] : "unknown";
  }
  if(!HW.arch){
    const ua = navigator.userAgent;
    HW.arch = /arm64|aarch64/i.test(ua) ? "arm64"
            : /x86_64|Win64|x64|WOW64/i.test(ua) ? "x86"
            : /armv7|arm/i.test(ua) ? "arm" : "x86";
    HW.bits = /64|WOW64/i.test(ua) ? "64" : "32";
  }

  /* GPU via WebGL */
  try{
    const cv = document.createElement("canvas");
    const gl = cv.getContext("webgl2") || cv.getContext("webgl") || cv.getContext("experimental-webgl");
    if(gl){
      const ext = gl.getExtension("WEBGL_debug_renderer_info");
      HW.gpu = (ext && gl.getParameter(ext.UNMASKED_RENDERER_WEBGL)) || gl.getParameter(gl.RENDERER) || "";
      HW.gpuVendor = (ext && gl.getParameter(ext.UNMASKED_VENDOR_WEBGL)) || gl.getParameter(gl.VENDOR) || "";
      HW.glVer = gl.getParameter(gl.VERSION) || "";
      const lose = gl.getExtension("WEBGL_lose_context"); if(lose) lose.loseContext();
    }
  }catch(e){}
  HW.gpu = cleanGpu(HW.gpu) || "generic display adapter";

  /* Memory */
  if(navigator.deviceMemory){ HW.memGB = navigator.deviceMemory; }
  if(performance && performance.memory && performance.memory.jsHeapSizeLimit){
    HW.heapMB = Math.round(performance.memory.jsHeapSizeLimit/1048576);
  }
  if(HW.memGB) HW.memKB = HW.memGB * 1024 * 1024;
  else if(HW.heapMB) HW.memKB = HW.heapMB * 1024;      // best guess from the JS heap ceiling
  else HW.memKB = 0;

  HW.w = screen.width; HW.h = screen.height; HW.depth = screen.colorDepth;
  HW.dpr = Math.round((window.devicePixelRatio||1)*100)/100;
  HW.touch = (navigator.maxTouchPoints||0) > 0;
  const c = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
  if(c){ HW.net = c.effectiveType || ""; HW.down = c.downlink || 0; }
  try{ HW.tz = Intl.DateTimeFormat().resolvedOptions().timeZone; }catch(e){}
  try{
    if(navigator.storage && navigator.storage.estimate){
      const q = await navigator.storage.estimate();
      if(q && q.quota) HW.quotaGB = Math.round(q.quota/1073741824*10)/10;
    }
  }catch(e){}
  HW.lang = navigator.language || "";

  /* Labels for the BIOS screen */
  const archName = {x86:"x86",arm:"ARM",arm64:"ARM64","x86_64":"x86-64"}[HW.arch] || HW.arch;
  HW.cpuLabel = `${archName}${HW.bits?"-"+HW.bits:""} · ${HW.cores||"?"} logical core${HW.cores===1?"":"s"}`;
  HW.memLabel = HW.memGB ? `${HW.memGB} GB reported`
              : HW.heapMB ? `${HW.heapMB} MB heap ceiling`
              : "not reported by this browser";
}


/* ================= Local commands ================= */
/* Anything not listed here is sent to the server registry.               */
const LOCAL={};
const local=(names,fn)=>[].concat(names).forEach(n=>LOCAL[n]=fn);

local(["cls","clear"],()=>{out.innerHTML="";LOG=[];});

local("crt",(a)=>{
  const v=(a[0]||"").toLowerCase();
  const off = v==="off"?true : v==="on"?false : !screenEl.classList.contains("crt-off");
  screenEl.classList.toggle("crt-off",off);
  print(`CRT effect <span class="W">${off?"off":"on"}</span>.`);
});

local("client",()=>{
  const r=[];
  const row=(k,v,cls)=>r.push(`  <span class="a">${esc(pad(k,19))}</span><span class="${cls||"W"}">${esc(pad(v,45))}</span>`);
  row("Processor",HW.cpuLabel||"not reported",HW.cpuLabel?"W":"d");
  row("Memory",HW.memLabel,HW.memGB?"W":"d");
  row("Operating System",osLabel());
  if(HW.model) row("Model",HW.model);
  row("Browser",HW.browser||"unknown");
  row("Display Adapter",HW.gpu);
  if(HW.gpuVendor) row("Adapter Vendor",HW.gpuVendor,"d");
  row("Video Mode",`${HW.w}x${HW.h} · ${HW.depth}-bit · ${HW.dpr}x scale`);
  row("Pointing Device",HW.touch?"touch screen":"mouse / trackpad");
  row("Network",HW.net?`${HW.net}${HW.down?" · "+HW.down+" Mbit/s downlink":""}`:"not reported",HW.net?"W":"d");
  if(HW.quotaGB) row("Local Storage",HW.quotaGB+" GB quota");
  row("Locale",`${HW.lang}${HW.tz?" · "+HW.tz:""}`);
  r.push(pad("",66));
  r.push(`  <span class="d">${esc(pad("Read live from your browser. Exact CPU and RAM",62))}</span>  `);
  r.push(`  <span class="d">${esc(pad("model names are withheld for privacy reasons.",62))}</span>  `);
  panel("YOUR MACHINE",r);
});

local("shot",(a)=>{
  const t=(a[0]||"supply").toLowerCase();
  print(`<span class="d">Rendering ${esc(t)} · 320×200 · 16 colours</span>`);
  print(sceneShot(t));
});

local("ansi",()=>{
  const S = CFG.stats || {};
  const facts = [
    "since 2003",
    S.files ? num(S.files)+" files" : null,
    S.gb ? S.gb+" GB" : null,
    S.servers ? S.servers+" servers tracked" : null
  ].filter(Boolean).join(" · ");
  print(logoANSI()); print();
  print(`<span class="C">${esc("═".repeat(56))}</span>`);
  print(`  <span class="Y">W O L F F I L E S . E U</span>`);
  print(`  <span class="d">${esc(facts)}</span>`);
  print(`<span class="C">${esc("═".repeat(56))}</span>`);
});

local("credits",()=>{
  const L=["","<span class=\'Y\'>WOLFFILES.EU</span>","",
   "<span class=\'W\'>Development &amp; operations</span>","Wahke","",
   "<span class=\'W\'>Servers &amp; community</span>","Everyone running a Wolffiles server","",
   "<span class=\'W\'>Uploads &amp; archive care</span>","Every uploader since 2003","",
   "<span class=\'W\'>Thanks to</span>","Splash Damage · id Software · the ET: Legacy team","",
   "<span class=\'d\'>And to everyone still playing.</span>",""];
  let i=0;
  const t=setInterval(()=>{print(L[i++]);if(i>=L.length)clearInterval(t);},reduce()?0:520);
});

local("alias",(a)=>{
  if(!a.length){
    const k=Object.keys(state.alias);
    if(!k.length){print(`<span class="d">No aliases set. Example: alias s=servers</span>`);return;}
    k.forEach(x=>print(`  <span class="W">${pad(x,10)}</span><span class="a">= ${esc(state.alias[x])}</span>`)); return;}
  const s=a.join(" "), i=s.indexOf("=");
  if(i<1){pwarn("Usage: alias short=command");return;}
  state.alias[s.slice(0,i).trim().toLowerCase()]=s.slice(i+1).trim();
  print(`<span class="G">Alias set.</span> <span class="d">Lives until you close the tab.</span>`);
});

local("log",()=>{
  const blob=new Blob([LOG.join("\n")],{type:"text/plain"});
  const url=URL.createObjectURL(blob);
  const a=document.createElement("a"); a.href=url; a.download="WOLFDOS.LOG"; a.click();
  setTimeout(()=>URL.revokeObjectURL(url),4000);
  print(`<span class="G">WOLFDOS.LOG saved.</span> ${LOG.length} lines`);
});

local("edit",(a)=>{
  const name=(a[0]||"SCRATCH.TXT").toUpperCase();
  openEditor(name,state.scratch,(txt)=>{
    state.scratch=txt;
    print(`<span class="G">${esc(name)} saved to the local scratch buffer.</span> ${txt.length} bytes`);
    print(`<span class="d">Server-side config editing is not wired up yet.</span>`);
  });
});

local("qbasic",()=>{
  state.mode="basic"; state.basic={};
  print(`<span class="W">WolfBASIC 1.0</span> <span class="d">— 24,576 bytes free</span>`);
  print(`<span class="d">Type a line number followed by a statement. RUN · LIST · NEW · EXIT</span>`);
  print(`<span class="d">Supports: PRINT, LET, FOR/NEXT, IF..THEN, GOTO, REM, END</span>`);
});

local("exit",()=>{
  print(`<span class="d">Shutting down WolfDOS …</span>`);
  setTimeout(()=>{location.href=@json(config('console.site_url'));},600);
});

local("format",(a)=>{
  if(!/^c:?$/i.test(a[0]||"")){pwarn("Usage: format c:");return;}
  print(`<span class="R">WARNING: ALL DATA ON DRIVE C: WILL BE LOST!</span>`);
  progress("Formatting the archive",()=>print(`<span class="Y">Nice try.</span> <span class="d">The archive stays right where it is.</span>`),1500);
});
local("doom",()=>{
  print(`<span class="R">DOOM.EXE</span> not found.`);
  print(`<span class="d">But ET runs on this machine. Type servers.</span>`);
});
local(["win","windows"],()=>perr("Bad command or file name"));
local("deltree",()=>perr("Access denied. And honestly: no."));

function panel(title,rows,w=66){
  const t=" "+title+" ";
  let s=`<span class="hd">${esc("╔"+t+"═".repeat(Math.max(0,w-t.length))+"╗")}</span>\n`;
  rows.forEach(r=>{s+="║"+r+"║\n";});
  s+=`<span class="hd">${esc("╚"+"═".repeat(w)+"╝")}</span>`;
  print(`<div class="panel">${s}</div>`);
}

/* ================= Editor ================= */
let edSave=null;
function openEditor(name,text,onSave){
  edname.textContent=name; edarea.value=text; edSave=onSave;
  edit.classList.add("on"); edit.setAttribute("aria-hidden","false");
  line.hidden=true; setTimeout(()=>{edarea.focus();edarea.setSelectionRange(0,0);updPos();},0);
}
function closeEditor(){
  edit.classList.remove("on"); edit.setAttribute("aria-hidden","true");
  line.hidden=false; edSave=null; cmd.focus(); renderEcho();
}
function updPos(){
  const v=edarea.value.slice(0,edarea.selectionStart), rows=v.split("\n");
  edpos.textContent=`Ln ${rows.length}  Col ${rows[rows.length-1].length+1}`;
}
edarea.addEventListener("keyup",updPos);
edarea.addEventListener("click",updPos);
edarea.addEventListener("keydown",(e)=>{
  if(e.key==="Escape"){e.preventDefault();closeEditor();print(`<span class="d">Editor closed.</span>`);return;}
  if(e.key==="F2"||(e.key.toLowerCase()==="s"&&(e.ctrlKey||e.metaKey))){
    e.preventDefault(); const f=edSave, t=edarea.value; closeEditor(); if(f)f(t); return;}
  if(e.key==="Tab"){e.preventDefault();
    const s=edarea.selectionStart;
    edarea.value=edarea.value.slice(0,s)+"  "+edarea.value.slice(edarea.selectionEnd);
    edarea.selectionStart=edarea.selectionEnd=s+2;}
});



/* ================= BASIC ================= */
function basicLine(raw){
  const t=raw.trim();
  if(!t) return;
  const up=t.toUpperCase();
  if(up==="EXIT"||up==="SYSTEM"){state.mode="shell";print("Ok — back to WolfDOS.");return;}
  if(up==="NEW"){state.basic={};print("Ok");return;}
  if(up==="LIST"){
    Object.keys(state.basic).map(Number).sort((a,b)=>a-b)
      .forEach(n=>print(`<span class="d">${n}</span> <span class="a">${esc(state.basic[n])}</span>`));
    print("Ok"); return;}
  if(up==="RUN"){basicRun();return;}
  const m=t.match(/^(\d+)\s*(.*)$/);
  if(m){ if(m[2]) state.basic[+m[1]]=m[2]; else delete state.basic[+m[1]]; return; }
  perr("Syntax error");
}
function basicRun(){
  const lines=Object.keys(state.basic).map(Number).sort((a,b)=>a-b);
  const vars={}, stack=[]; let pc=0, steps=0;
  const evl=(x)=>{
    let s=x.replace(/\b([A-Z][A-Z0-9]*)\b/gi,(mm)=>{
      if(["AND","OR","NOT"].includes(mm.toUpperCase()))return mm;
      return (mm in vars)?vars[mm]:(mm.toUpperCase() in vars?vars[mm.toUpperCase()]:mm);});
    try{ return Function('"use strict";return ('+s+')')(); }catch(e){ return NaN; }
  };
  while(pc<lines.length){
    if(++steps>5000){perr("Too many steps — aborted.");return;}
    const ln=lines[pc], src=state.basic[ln].trim(), U=src.toUpperCase();
    if(U.startsWith("REM")){pc++;continue;}
    if(U==="END"){break;}
    if(U.startsWith("PRINT")){
      const arg=src.slice(5).trim();
      if(!arg) print("");
      else{
        const parts=arg.split(";").map(s=>s.trim()).filter(Boolean);
        print(parts.map(p=>{
          const q=p.match(/^"(.*)"$/); return q?esc(q[1]):esc(String(evl(p)));
        }).join(""));
      }
      pc++;continue;}
    if(U.startsWith("LET ")||/^[A-Z][A-Z0-9]*\s*=/i.test(src)){
      const s=src.replace(/^LET\s+/i,""), i=s.indexOf("=");
      vars[s.slice(0,i).trim().toUpperCase()]=evl(s.slice(i+1));
      pc++;continue;}
    if(U.startsWith("FOR ")){
      const m=src.match(/^FOR\s+([A-Z][A-Z0-9]*)\s*=\s*(.+?)\s+TO\s+(.+?)(?:\s+STEP\s+(.+))?$/i);
      if(!m){perr(`Syntax error in ${ln}`);return;}
      const v=m[1].toUpperCase();
      vars[v]=evl(m[2]);
      stack.push({v,to:evl(m[3]),step:m[4]?evl(m[4]):1,pc});
      pc++;continue;}
    if(U.startsWith("NEXT")){
      const f=stack[stack.length-1];
      if(!f){perr(`NEXT without FOR in ${ln}`);return;}
      vars[f.v]+=f.step;
      if((f.step>0&&vars[f.v]<=f.to)||(f.step<0&&vars[f.v]>=f.to)) pc=f.pc+1;
      else {stack.pop();pc++;}
      continue;}
    if(U.startsWith("IF ")){
      const m=src.match(/^IF\s+(.+?)\s+THEN\s+(.+)$/i);
      if(!m){perr(`Syntax error in ${ln}`);return;}
      if(evl(m[1].replace(/(?<![<>!])=(?!=)/g,"=="))){
        const sub=m[2].trim(), su=sub.toUpperCase();
        if(su.startsWith("GOTO")){const g=+su.split(/\s+/)[1];const idx=lines.indexOf(g);
          if(idx<0){perr("Undefined line "+g);return;} pc=idx; continue;}
        if(su.startsWith("PRINT")){
          const arg=sub.slice(5).trim();
          const parts=arg.split(";").map(s=>s.trim()).filter(Boolean);
          print(parts.map(p=>{const q=p.match(/^"(.*)"$/);return q?esc(q[1]):esc(String(evl(p)));}).join(""));
        } else if(/^[A-Z][A-Z0-9]*\s*=/i.test(sub)){
          const i=sub.indexOf("="); vars[sub.slice(0,i).trim().toUpperCase()]=evl(sub.slice(i+1));
        }
      }
      pc++;continue;}
    if(U.startsWith("GOTO")){
      const g=+U.split(/\s+/)[1], idx=lines.indexOf(g);
      if(idx<0){perr("Undefined line "+g);return;}
      pc=idx;continue;}
    perr(`Syntax error in ${ln}`);return;
  }
  print("Ok");
}



/* ================= Execution ================= */
async function exec(raw){
  const input=raw.trim();
  print(`<span class="a">${esc(CFG.prompt)}</span><span class="W">${esc(raw)}</span>`);

  if(state.mode==="basic"){ basicLine(raw); return; }
  if(!input) return;

  state.hist.push(input); state.hi=state.hist.length;

  let text=input;
  const first=text.split(/\s+/)[0].toLowerCase();
  if(state.alias[first]) text=state.alias[first]+text.slice(first.length);

  const parts=text.split(/\s+/), name=parts[0].toLowerCase(), args=parts.slice(1);

  if(LOCAL[name]){
    try{ LOCAL[name](args); }catch(e){ perr("Internal error: "+e.message); }
    return;
  }

  const waiting=print(`<span class="d">…</span>`);
  try{
    const r=await fetch(CFG.exec,{
      method:"POST",
      headers:{"Content-Type":"application/json","Accept":"application/json",
               "X-CSRF-TOKEN":CFG.csrf,"X-Requested-With":"XMLHttpRequest"},
      body:JSON.stringify({cmd:text})
    });

    if(r.status===429){ waiting.remove(); perr("Slow down — too many commands. Try again in a moment."); return; }
    if(r.status===419){ waiting.remove(); perr("Session expired. Reload the page."); return; }
    if(!r.ok){ waiting.remove(); perr("The server returned an error ("+r.status+")."); return; }

    const d=await r.json();
    waiting.remove();

    if(d.prompt) CFG.prompt=d.prompt;
    if(Array.isArray(d.commands)) CFG.commands=d.commands;

    const show=()=>{ if(d.out) print(d.out); };

    if(d.meta && d.meta.progress) progress(d.meta.progress.label||"Working",show,1100);
    else show();

  }catch(e){
    waiting.remove();
    perr("Could not reach the server.");
  }
}

/* ================= Input ================= */
function renderEcho(){
  const v=cmd.value, i=cmd.selectionStart ?? v.length;
  const focused=document.activeElement===cmd;
  echo.innerHTML=esc(v.slice(0,i))+`<span class="cur${focused?" on":""}">${v[i]?esc(v[i]):"&nbsp;"}</span>`+esc(v.slice(i+1));
}
const refreshPrompt=()=>{ps1.textContent = state.mode==="basic" ? "Ok> " : CFG.prompt;};
["input","keyup","click","focus","blur"].forEach(ev=>cmd.addEventListener(ev,renderEcho));

cmd.addEventListener("keydown",(e)=>{
  if(e.key==="Enter"){
    const v=cmd.value; cmd.value=""; renderEcho();
    exec(v).then(refreshPrompt); e.preventDefault(); return;}
  if(e.key==="ArrowUp"){
    if(state.hi===state.hist.length)state.stash=cmd.value;
    if(state.hi>0){state.hi--;cmd.value=state.hist[state.hi];}
    setTimeout(renderEcho,0); e.preventDefault(); return;}
  if(e.key==="ArrowDown"){
    if(state.hi<state.hist.length){state.hi++;
      cmd.value=state.hi===state.hist.length?state.stash:state.hist[state.hi];}
    setTimeout(renderEcho,0); e.preventDefault(); return;}
  if(e.key==="Escape"){cmd.value="";renderEcho();e.preventDefault();return;}
  if(e.key==="Tab"){
    e.preventDefault();
    const v=cmd.value, sp=v.lastIndexOf(" ");
    if(sp!==-1) return;
    const pool=CFG.commands.concat(Object.keys(LOCAL),Object.keys(state.alias));
    const hits=[...new Set(pool)].filter(x=>x.toLowerCase().startsWith(v.toLowerCase())).sort();
    if(hits.length===1)cmd.value=hits[0];
    else if(hits.length>1){
      print(`<span class="a">${esc(CFG.prompt)}</span><span class="W">${esc(v)}</span>`);
      print(`<span class="d">${hits.map(esc).join("   ")}</span>`);}
    renderEcho(); return;}
  if(e.key==="F1"){e.preventDefault();cmd.value="";renderEcho();exec("help").then(refreshPrompt);return;}
  if(e.key.toLowerCase()==="l"&&e.ctrlKey){e.preventDefault();out.innerHTML="";LOG=[];return;}
  setTimeout(renderEcho,0);
});

document.addEventListener("mouseup",(e)=>{
  if(window.getSelection().toString())return;
  if(e.target.tagName==="A"||edit.classList.contains("on"))return;
  cmd.focus();});
document.addEventListener("touchend",(e)=>{
  if(e.target.tagName!=="A"&&!edit.classList.contains("on"))cmd.focus();},{passive:true});

const clock=document.getElementById("clock");
const tick=()=>clock.textContent=new Date().toLocaleTimeString("en-GB",{hour:"2-digit",minute:"2-digit"});
tick(); setInterval(tick,15000);

/* ================= Boot ================= */
function memoryTest(done){
  const totK = M.memKB || 0;
  const label="Memory Testing    : ";
  const el=print(label+"0K");
  const finish=()=>{
    el.innerHTML = totK
      ? label+`<span class="W">${num(totK)}K</span> <span class="G">OK</span> <span class="d">(${M.memGB} GB)</span>`
      : label+`<span class="d">not readable</span>`;
  };
  if(!totK || reduce()){ finish(); done(); return; }
  const stepK=Math.ceil(totK/28);
  let cur=0;
  const t=setInterval(()=>{
    cur=Math.min(totK,cur+stepK);
    el.innerHTML=label+num(cur)+"K";
    if(cur>=totK){clearInterval(t);finish();setTimeout(done,140);}
  },26);
}

const M = CFG.machine || {};

const BOOT=[
 ["<span class='W'>WOLFFILES BIOS v1.0</span>  Copyright (C) 2003-2026, Wolffiles.eu",60],
 ["",20],
 [()=>`Host              : <span class='W'>${esc(M.host||"web01")}</span>`,40],
 [()=>`Main Processor    : <span class='W'>${esc(M.cpu||"unknown")}</span>`,40],
 [()=>M.cpu_detail ? `Cores             : <span class='W'>${esc(M.cpu_detail)}</span>` : null,40],
 ["@MEM",0],
 [()=>`Operating System  : <span class='W'>${esc(M.os||"")}</span>`,40],
 [()=>`Kernel            : <span class='W'>${esc((M.kernel||"")+" · "+(M.arch||""))}</span>`,40],
 [()=>{
   if(M.uptime) {
     const ld = M.load ? `  <span class='d'>load ${esc(M.load)}</span>` : "";
     return `Uptime            : <span class='W'>${esc(M.uptime)}</span>${ld}`;
   }
   if(M.load) return `Load average      : <span class='W'>${esc(M.load)}</span>`;
   return null;
 },40],
 ["",20],
 ["Connecting to WOLFFILES.EU …",200],
 [()=>`  Archive          : <span class='G'>online</span>`,80],
 [()=>`  Tracker          : <span class='G'>online</span>`,80],
 [()=>CFG.boot.user
    ? `  Session          : <span class='W'>${esc(CFG.boot.user)}</span>${CFG.boot.admin?" <span class='Y'>[admin]</span>":""}`
    : `  Session          : <span class='d'>guest</span>`,80],
 ["",30],
 ["<span class='W'>Starting WolfDOS {{ $version }} …</span>",380],
 ["",40]
];

function boot(){
  let i=0;
  const step=()=>{
    if(i>=BOOT.length){ready();return;}
    const [h,d]=BOOT[i++];
    if(h==="@MEM"){ memoryTest(step); return; }
    const txt = typeof h==="function" ? h() : h;
    if(txt===null||txt===undefined){ step(); return; }
    print(txt);
    setTimeout(step,reduce()?0:d);};
  step();
}

function ready(){
  print(`<span class="Y">╔══════════════════════════════════════════════════════╗</span>`);
  print(`<span class="Y">║</span>   <span class="W">W O L F D O S   {{ $version }}</span>                            <span class="Y">║</span>`);
  print(`<span class="Y">║</span>   <span class="a">The command line for Enemy Territory &amp; RtCW</span>        <span class="Y">║</span>`);
  print(`<span class="Y">╚══════════════════════════════════════════════════════╝</span>`);
  print();
  print(`<span class="W">help</span> lists everything · <span class="W">dir</span> browses the archive · <span class="W">servers</span> goes live`);
  print(`<span class="d">Also try: msd · client · top · ansi · qbasic</span>`);
  print();
  line.hidden=false; refreshPrompt(); renderEcho(); cmd.focus();
  const q=new URLSearchParams(location.search).get("cmd")||location.hash.slice(1);
  if(q) q.split(";").forEach((c,i)=>setTimeout(()=>exec(decodeURIComponent(c)).then(refreshPrompt),300+i*250));
}

detectHW().then(boot).catch(boot);
</script>
</body>
</html>
