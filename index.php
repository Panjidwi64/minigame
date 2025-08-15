<?php
/**
 * ethereum_os_fps_waitlist.php — FINAL with Videotron + Autoplay handling
 * Single‑file PHP + Three.js mini game (first‑person) to hunt "waitlist codes".
 * Desktop: WASD + Mouse (E to claim). Mobile: dual pads + button.
 *
 * Place a video file at: ./videos/ethereum_intro.mp4
 */

// ========================= SERVER: SIMPLE API ========================= //
session_start();
header('X-Game: Ethereum_OS_FPS');

// 1) Define your waitlist codes here (can be any strings)
$WAITLIST_CODES = [
  'ETHOS-WL-9F2A', 'ETHOS-WL-7K0X', 'ETHOS-WL-42GM', 'ETHOS-WL-Q1P7',
  'ETHOS-WL-88ZX', 'ETHOS-WL-LUMA', 'ETHOS-WL-OS77', 'ETHOS-WL-CORE',
  'ETHOS-WL-BEAC', 'ETHOS-WL-NOVA'
];

$STATE_FILE = __DIR__ . '/codes_state.json';

function load_state($fallback_to_session = true) {
  global $STATE_FILE;
  if (is_readable($STATE_FILE)) {
    $json = file_get_contents($STATE_FILE);
    $data = json_decode($json, true);
    if (is_array($data)) return $data;
  }
  if ($fallback_to_session) {
    if (!isset($_SESSION['codes_state'])) $_SESSION['codes_state'] = [];
    return $_SESSION['codes_state'];
  }
  return [];
}

function save_state($state) {
  global $STATE_FILE;
  $json = json_encode($state, JSON_PRETTY_PRINT);
  // Try file first
  if (@file_put_contents($STATE_FILE, $json) !== false) return true;
  // Fallback to session
  $_SESSION['codes_state'] = $state;
  return false;
}

function json_response($arr, $code = 200) {
  http_response_code($code);
  header('Content-Type: application/json');
  echo json_encode($arr);
  exit;
}

if (isset($_GET['action']) && $_GET['action'] === 'claim') {
  $id = isset($_GET['pickup']) ? (int)$_GET['pickup'] : -1;
  $total = count($WAITLIST_CODES);
  if ($id < 0 || $id >= $total) {
    json_response(['ok' => false, 'error' => 'Invalid pickup id'], 400);
  }

  $state = load_state();
  if (!isset($state['claimed'])) $state['claimed'] = [];

  if (in_array($id, $state['claimed'])) {
    json_response(['ok' => false, 'error' => 'Already claimed', 'already' => true]);
  }

  $code = $WAITLIST_CODES[$id];
  $state['claimed'][] = $id;
  save_state($state);

  json_response(['ok' => true, 'code' => $code, 'claimed' => $state['claimed']]);
}

// ========================= CLIENT: HTML + CSS + JS ========================= //
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1" />
  <title>Ethereum_OS • Waitlist Hunt (FPS)</title>
  <style>
    :root{
      --bg:#0b0f14; --fg:#e6f1ff; --muted:#8aa1b2; --accent:#66e1ff; --accent2:#a366ff; --danger:#ff5f8a;
      --panel:rgba(255,255,255,0.06); --glass:rgba(102,225,255,0.08);
    }
    *{box-sizing:border-box}
    html,body{height:100%;margin:0;background:radial-gradient(1000px 600px at 50% 10%,#121b25 0%, #0b0f14 60%, #07090c 100%);color:var(--fg);font-family:ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace}
    a{color:var(--accent)}

    #hud{position:fixed;inset:0;pointer-events:none}
    #topbar{position:absolute;left:0;right:0;top:0;padding:8px 12px;display:flex;align-items:center;gap:12px;backdrop-filter:blur(6px);}
    .chip{pointer-events:auto;display:inline-flex;align-items:center;gap:8px;border:1px solid var(--glass);background:var(--panel);padding:6px 10px;border-radius:999px;font-size:12px;letter-spacing:.08em;text-transform:uppercase}
    .brand{font-weight:700;color:var(--accent)}
    .stat{opacity:.9}

    #centerMsg{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);text-align:center;max-width:90vw}
    #centerMsg .title{font-size:clamp(18px,4vw,28px);letter-spacing:.1em;text-transform:uppercase;margin-bottom:8px}
    #centerMsg .subtitle{color:var(--muted);font-size:12px}

    #toast{position:absolute;left:50%;bottom:16px;transform:translateX(-50%);background:var(--panel);border:1px solid var(--glass);padding:10px 14px;border-radius:12px;display:none}

    canvas{display:block;width:100vw;height:100vh}

    /* Mobile Controls */
    @media (hover:none){
      #mobileCtrls{position:fixed;inset:0;pointer-events:none}
      .pad{position:absolute;width:min(200px,40vw);height:min(200px,40vw);border:1px dashed var(--glass);border-radius:16px;pointer-events:auto}
      #padMove{left:12px;bottom:12px}
      #padLook{right:12px;bottom:12px}
      .btn{position:absolute;right:12px;bottom:calc(12px + min(200px,40vw) + 12px);pointer-events:auto}
      button{background:var(--panel);border:1px solid var(--glass);color:var(--fg);padding:10px 14px;border-radius:12px}
    }

    /* Pickup overlay */
    #codeReveal{position:fixed;inset:0;background:rgba(0,0,0,.55);display:none;align-items:center;justify-content:center}
    #codeCard{background:linear-gradient(135deg,rgba(102,225,255,.12),rgba(163,102,255,.12));border:1px solid var(--glass);border-radius:20px;padding:18px 20px;max-width:92vw}
    #codeCard h3{margin:0 0 6px 0;font-size:18px;letter-spacing:.12em;text-transform:uppercase}
    #codeValue{font-size:20px;font-weight:800;color:var(--accent)}
    #closeCard{margin-top:10px}

    /* Retro scanlines */
    #scan{position:fixed;inset:0;background:repeating-linear-gradient(transparent,transparent 2px,rgba(255,255,255,0.02) 3px);mix-blend-mode:overlay;pointer-events:none}
    /* small hint for video missing */
    #videoHint{position:fixed;left:12px;bottom:12px;padding:8px 10px;border-radius:8px;background:var(--panel);border:1px solid var(--glass);font-size:12px;pointer-events:auto}
  </style>
</head>
<body>
  <div id="hud">
    <div id="topbar">
      <div class="chip brand">Ethereum_OS</div>
      <div class="chip stat">Objective: Temukan kode waitlist (<?= count($WAITLIST_CODES) ?>)</div>
      <div class="chip stat">Ditemukan: <span id="foundCount">0</span></div>
      <div class="chip stat">Tips: Desktop = WASD + Mouse (klik untuk lock). Mobile = dua pad.</div>
    </div>
    <div id="centerMsg">
      <div class="title">Waitlist Hunt — Masuk ke Sistem</div>
      <div class="subtitle">Gerak ke kubus bercahaya dan tekan <b>E</b> / tap untuk klaim kode.</div>
    </div>
    <div id="toast"></div>
  </div>

  <div id="codeReveal">
    <div id="codeCard">
      <h3>KODE WAITLIST</h3>
      <div id="codeValue">-</div>
      <button id="closeCard">Tutup</button>
    </div>
  </div>

  <div id="mobileCtrls" hidden>
    <div id="padMove" class="pad"></div>
    <div id="padLook" class="pad"></div>
    <div class="btn"><button id="btnInteract">KLAIM (E)</button></div>
  </div>

  <div id="scan"></div>
  <div id="videoHint">Letakkan video di <code>/videos/ethereum_intro.mp4</code> — tap layar jika tidak otomatis</div>

  <canvas id="game"></canvas>

  <!-- Hidden video element(s) used as texture source -->
  <!-- Put your video file at ./videos/ethereum_intro.mp4 -->
  <video id="videoSource" playsinline muted loop preload="auto" style="display:none"></video>

  <!-- Three.js + fallback loader -->
  <script src="https://unpkg.com/three@0.160.0/build/three.min.js"></script>
  <script>
    if (!window.THREE) {
      var s = document.createElement('script');
      s.src = 'https://cdn.jsdelivr.net/npm/three@0.160.0/build/three.min.js';
      document.head.appendChild(s);
    }
  </script>

  <script>
  // ========================= CLIENT GAME CODE with videotron + robust autoplay ========================= //
  (function(){
    function init(){
      if (!window.THREE) return setTimeout(init, 50);

      const API_CLAIM = location.pathname + '?action=claim&pickup=';
      const canvas = document.getElementById('game');
      const toast = document.getElementById('toast');
      const centerMsg = document.getElementById('centerMsg');
      const foundCountEl = document.getElementById('foundCount');
      const codeReveal = document.getElementById('codeReveal');
      const codeValue = document.getElementById('codeValue');
      const closeCard = document.getElementById('closeCard');
      const videoHint = document.getElementById('videoHint');

      const videoEl = document.getElementById('videoSource');
      // set video source relative to this file
      videoEl.src = 'videos/ethereum_intro.mp4';
      videoEl.crossOrigin = 'anonymous';
      videoEl.muted = true; // muted so autoplay works on mobile/desktop
      videoEl.loop = true;
      videoEl.playsInline = true;
      videoEl.preload = 'auto';

      // Small helper to attempt to play video; returns promise that resolves true/false
      function attemptPlay(){
        try {
          const p = videoEl.play();
          if (!p) return Promise.resolve(!videoEl.paused);
          return p.then(()=>true).catch(()=>false);
        } catch(e){ return Promise.resolve(false); }
      }

      // If autoplay blocked, we'll wait for first user gesture (click/touch/pointerdown)
      let autoplaySucceeded = false;
      attemptPlay().then(ok=>{
        autoplaySucceeded = !!ok;
        if (autoplaySucceeded) videoHint.style.display='none';
        else videoHint.style.display='block';
      });

      function onFirstGesture(){
        attemptPlay().then(ok=>{ if (ok) { autoplaySucceeded = true; videoHint.style.display='none'; removeGestureListeners(); } });
      }
      function removeGestureListeners(){
        window.removeEventListener('pointerdown', onFirstGesture);
        window.removeEventListener('touchstart', onFirstGesture);
        window.removeEventListener('click', onFirstGesture);
      }
      window.addEventListener('pointerdown', onFirstGesture, {passive:true});
      window.addEventListener('touchstart', onFirstGesture, {passive:true});
      window.addEventListener('click', onFirstGesture, {passive:true});

      const isMobile = matchMedia('(hover:none), (pointer:coarse)').matches;
      if (isMobile) document.getElementById('mobileCtrls').hidden = false;

      try {
        // Basic Three.js scene
        const renderer = new THREE.WebGLRenderer({canvas, antialias:true});
        renderer.setClearColor(0x05070a);
        const scene = new THREE.Scene();
        const camera = new THREE.PerspectiveCamera(70, innerWidth/innerHeight, 0.1, 2000);
        camera.position.set(0, 1.6, 5);

        function resize(){
          const dpr = Math.min(2, window.devicePixelRatio || 1);
          renderer.setSize(innerWidth, innerHeight, false);
          renderer.setPixelRatio(dpr);
          camera.aspect = innerWidth/innerHeight; camera.updateProjectionMatrix();
        }
        resize(); window.addEventListener('resize', resize);

        const ambient = new THREE.AmbientLight(0x88aaff, 0.25); scene.add(ambient);
        const dir = new THREE.DirectionalLight(0xaaccff, 1.0); dir.position.set(5,10,2); scene.add(dir);

        // Floor + grid
        const floorGeom = new THREE.PlaneGeometry(800, 200, 20, 20);
        const floorMat = new THREE.MeshStandardMaterial({color:0x0b1016, metalness:0.6, roughness:0.8});
        const floor = new THREE.Mesh(floorGeom, floorMat); floor.rotation.x = -Math.PI/2; scene.add(floor);
        const grid = new THREE.GridHelper(800, 200, 0x224455, 0x112233); grid.position.y=0.01; scene.add(grid);

        // Neon pillars
        const pillarGeom = new THREE.BoxGeometry(0.3, 3, 0.3);
        for(let i=-60;i<=60;i++){
          const mat1 = new THREE.MeshStandardMaterial({color:0x66e1ff, emissive:0x113344, emissiveIntensity:0.8, metalness:0.8, roughness:0.2});
          const mat2 = new THREE.MeshStandardMaterial({color:0xa366ff, emissive:0x331144, emissiveIntensity:0.8, metalness:0.8, roughness:0.2});
          const p1 = new THREE.Mesh(pillarGeom, mat1); p1.position.set(-8,1.5,i*6); scene.add(p1);
          const p2 = new THREE.Mesh(pillarGeom, mat2); p2.position.set( 8,1.5,i*6+3); scene.add(p2);
        }

        // Pickups
        const PICKUP_COUNT = <?= count($WAITLIST_CODES) ?>;
        const pickups = [];
        const sphere = new THREE.SphereGeometry(0.3, 24, 24);
        for(let i=0;i<PICKUP_COUNT;i++){
          const hue = (i/PICKUP_COUNT)*360;
          const mat = new THREE.MeshStandardMaterial({color:new THREE.Color(`hsl(${hue}, 80%, 60%)`), emissive: new THREE.Color(`hsl(${hue}, 80%, 30%)`), emissiveIntensity: 1.2, metalness:0.4, roughness:0.3});
          const m = new THREE.Mesh(sphere, mat);
          m.position.set((i%2===0? -1.8:1.8), 1 + 0.1*i%1, -i*40 - 20);
          m.userData.id = i; m.userData.collected = false;
          const glowGeo = new THREE.RingGeometry(0.4, 0.5, 32);
          const glowMat = new THREE.MeshBasicMaterial({color:0xffffff, transparent:true, opacity:0.35, side:THREE.DoubleSide});
          const ring = new THREE.Mesh(glowGeo, glowMat);
          ring.rotation.x = -Math.PI/2; ring.position.y = 0.01; m.add(ring);
          scene.add(m); pickups.push(m);
        }

        // Videotron setup
        const videoTexture = new THREE.VideoTexture(videoEl);
        videoTexture.minFilter = THREE.LinearFilter; videoTexture.magFilter = THREE.LinearFilter; videoTexture.format = THREE.RGBFormat;

        const screens = [];
        // Large screen at the end (far)
        const bigGeo = new THREE.PlaneGeometry(40, 22.5); // scaled up 16:9
        const bigMat = new THREE.MeshBasicMaterial({map: videoTexture, side: THREE.DoubleSide});
        const bigScreen = new THREE.Mesh(bigGeo, bigMat);
        bigScreen.position.set(0, 12, -2500);
        // face the player
        scene.add(bigScreen); screens.push(bigScreen);

        // Several smaller screens along the path
        const smallGeo = new THREE.PlaneGeometry(16, 9);
        const positionsZ = [ -400, -800, -1300, -1800 ];
        positionsZ.forEach((zPos, idx)=>{
          const mat = new THREE.MeshBasicMaterial({map: videoTexture, side: THREE.DoubleSide});
          const s = new THREE.Mesh(smallGeo, mat);
          s.position.set((idx%2===0)? -12:12, 6, zPos);
          s.rotation.y = (idx%2===0)? 0.15: -0.15;
          scene.add(s); screens.push(s);
        });

        // Frames for screens
        screens.forEach(s => {
          const w = s.geometry.parameters.width + 0.8;
          const h = s.geometry.parameters.height + 0.8;
          const bezel = new THREE.BoxGeometry(w, h, 1);
          const frame = new THREE.Mesh(bezel, new THREE.MeshStandardMaterial({color:0x060606, metalness:0.8, roughness:0.4}));
          frame.position.copy(s.position); frame.position.z -= 0.6; frame.position.y = s.position.y;
          frame.rotation.copy(s.rotation);
          scene.add(frame);
        });

        // Controls
        let yaw = 0, pitch = 0; // radians
        const vel = {x:0, z:0};
        const keys = new Set();

        const pointerLocked = () => document.pointerLockElement === canvas;
        if (!isMobile) {
          canvas.addEventListener('click', () => { if (!pointerLocked()) canvas.requestPointerLock(); onFirstGesture(); });
          document.addEventListener('pointerlockchange', () => { centerMsg.style.display = pointerLocked()? 'none':'block'; });
          document.addEventListener('mousemove', (e)=>{
            if (!pointerLocked()) return;
            yaw   -= e.movementX * 0.0025;
            pitch -= e.movementY * 0.0020;
            pitch = Math.max(-Math.PI/2+0.01, Math.min(Math.PI/2-0.01, pitch));
          });
          document.addEventListener('keydown', (e)=>{ keys.add(e.code); if(e.code==='KeyE') tryInteract(); });
          document.addEventListener('keyup', (e)=>{ keys.delete(e.code); });
        }

        function showToast(msg){
          toast.textContent = msg; toast.style.display='block';
          clearTimeout(showToast._t); showToast._t = setTimeout(()=>toast.style.display='none', 1800);
        }

        // Mobile pads
        if (isMobile){
          const padMove = document.getElementById('padMove');
          const padLook = document.getElementById('padLook');
          const btnInteract = document.getElementById('btnInteract');
          function attachPad(el, onMove){
            let active=false, sx=0, sy=0;
            function pos(e){ const t=e.touches? e.touches[0]:e; const r=el.getBoundingClientRect(); return {x:t.clientX - (r.left+r.width/2), y:t.clientY - (r.top+r.height/2)}; }
            el.addEventListener('pointerdown',(e)=>{active=true; el.setPointerCapture(e.pointerId); const p=pos(e); sx=p.x; sy=p.y; onMove(0,0,true);});
            el.addEventListener('pointermove',(e)=>{ if(!active) return; const p=pos(e); onMove((p.x-sx)/80, (p.y-sy)/80, false); });
            el.addEventListener('pointerup',()=>{active=false; onMove(0,0,true);});
          }
          attachPad(padMove,(dx,dy,reset)=>{ if(reset){ vel.x=0; vel.z=0; return; } vel.x = THREE.MathUtils.clamp(dx, -1, 1); vel.z = THREE.MathUtils.clamp(dy, -1, 1); });
          attachPad(padLook,(dx,dy)=>{ yaw   -= dx * 0.04; pitch -= dy * 0.03; pitch = Math.max(-Math.PI/2+0.01, Math.min(Math.PI/2-0.01, pitch)); });
          btnInteract.addEventListener('click', ()=>{ onFirstGesture(); tryInteract(); });
        }

        function updateControls(dt){
          const speed = 8.0; // m/s (faster for long corridor)
          if(!isMobile){
            const forward = (keys.has('KeyW')?1:0) + (keys.has('ArrowUp')?1:0) - (keys.has('KeyS')?1:0) - (keys.has('ArrowDown')?1:0);
            const strafe  = (keys.has('KeyD')?1:0) + (keys.has('ArrowRight')?1:0) - (keys.has('KeyA')?1:0) - (keys.has('ArrowLeft')?1:0);
            vel.z = -forward; vel.x = strafe; // camera forward is -Z
          }
          const cs = Math.cos(yaw), sn=Math.sin(yaw);
          const vx = (vel.x*cs - vel.z*sn) * speed * dt;
          const vz = (vel.x*sn + vel.z*cs) * speed * dt;
          camera.position.x += vx; camera.position.z += vz; camera.rotation.set(pitch, yaw, 0, 'YXZ');
          camera.position.x = THREE.MathUtils.clamp(camera.position.x, -18, 18);
          camera.position.z = Math.min(5, camera.position.z); // don't go forward past start
        }

        function nearestPickup(){ let best=null, bestD=9999; for(const p of pickups){ if (p.userData.collected) continue; const d = p.position.distanceTo(camera.position); if (d < bestD){ bestD=d; best=p; } } return {obj:best, dist:bestD}; }

        let foundCount=0;
        function tryInteract(){
          const {obj, dist} = nearestPickup();
          if (!obj || dist>2.0){ showToast('Mendekat ke kubus untuk klaim'); return; }
          claimCode(obj.userData.id).then(res=>{
            if (res.ok){ obj.userData.collected = true; obj.visible=false; foundCount++; foundCountEl.textContent=foundCount; showCode(res.code); }
            else { showToast(res.already? 'Kode ini sudah diambil' : (res.error||'Gagal klaim')); }
          }).catch(()=>showToast('Jaringan error'));
        }

        function claimCode(id){ return fetch(API_CLAIM + id).then(r=>r.json()); }
        function showCode(code){ codeValue.textContent = code; codeReveal.style.display='flex'; }
        closeCard.addEventListener('click', ()=>{ codeReveal.style.display='none'; });
        codeReveal.addEventListener('click', (e)=>{ if(e.target===codeReveal) codeReveal.style.display='none'; });
        if (!isMobile){ document.addEventListener('keydown', (e)=>{ if(e.code==='KeyE') tryInteract(); }); }

        // Called on first user gesture to help autoplay video + other unlocks
        function onFirstGesture(){
          attemptPlay().then(ok=>{ if (ok){ autoplaySucceeded = true; videoHint.style.display='none'; removeGestureListeners(); } });
        }

        // initial attempt
        attemptPlay();

        let last=performance.now();
        function tick(now){
          const dt = Math.min(0.05, (now-last)/1000); last=now;
          updateControls(dt);
          for(const p of pickups){ if(p.userData.collected) continue; p.rotation.y += dt; p.position.y = 1 + Math.sin(now*0.002 + p.userData.id)*0.15; }
          renderer.render(scene, camera);
          requestAnimationFrame(tick);
        }
        requestAnimationFrame(tick);

      } catch (err) {
        console.error('Game init error:', err);
        alert('Terjadi kesalahan saat memuat game: ' + err.message);
      }
    }
    init();
  })();
  </script>
</body>
</html>
