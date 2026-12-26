(() => {
  "use strict";
  const $ = (q) => document.querySelector(q),
    all = (q) => Array.from(document.querySelectorAll(q));
  const root = $("#universe"),
    panels = all(".scene"),
    tabs = all(".track button"),
    rail = $(".rail"),
    galaxy = $("#stars"),
    ctx = galaxy.getContext("2d"),
    mq = matchMedia("(prefers-reduced-motion: reduce)");
  let world = 0,
    paused = mq.matches,
    inView = true,
    width = 0,
    height = 0,
    x = 0,
    y = 0,
    tx = 0,
    ty = 0,
    stars = [],
    time = 0,
    last = 0,
    frame = 0,
    warp = 0,
    angle = 0,
    turn = 0,
    drag = null,
    velocity = 0;
  const speak = (s) => ($("#status").textContent = s);
  function accessible(el, text) {
    el.title = text;
    el.setAttribute("aria-label", text);
  }
  // Fractal interstellar dust. Reproject the small cached sky only on resize.
  function clouds() {
    const c = $("#clouds"),
      g = c.getContext("2d");
    const w = (c.width = 620),
      h = (c.height = 430),
      map = g.createImageData(w, h);
    let seed = 169,
      rand = () =>
        (seed = (Math.imul(seed, 1664525) + 1013904223) >>> 0) / 4294967296;
    const field = Float32Array.from({ length: 65536 }, rand);
    const lerp = (a, b, t) => a + (b - a) * t;
    function noise(x, y) {
      const a = Math.floor(x),
        b = Math.floor(y),
        i = (a + b * 256) & 65535;
      x -= a;
      y -= b;
      x *= x * (3 - 2 * x);
      y *= y * (3 - 2 * y);
      return lerp(
        lerp(field[i], field[(i + 1) & 65535], x),
        lerp(field[(i + 256) & 65535], field[(i + 257) & 65535], x),
        y,
      );
    }
    function fog(u, v, oct) {
      let n = 0,
        m = 0.52;
      for (let i = 0; i < oct; i++) {
        n += m * noise(u, v);
        m *= 0.54;
        [u, v] = [1.7 * u + 1.12 * v + 8, 1.7 * v - 1.12 * u + 14];
      }
      return n;
    }
    for (let j = 0; j < h; j++)
      for (let i = 0; i < w; i++) {
        const x = i / w,
          y = j / h,
          k = (j * w + i) * 4;
        const u = x * 4,
          v = y * 2.9;
        const f = fog(u + 14, v + 18, 4),
          n = fog(u + f * 1.8, v + f, 7);
        const stripe = y - 1.03 + 0.94 * x + 0.43 * (f - 0.5);
        const d = Math.exp(-stripe * stripe * 26);
        const dens =
          (0.15 + d * 0.95) * Math.pow(Math.max(0, n - 0.3), 1.6) * 3.1;
        const gas = Math.max(
          0,
          Math.min(1, 1.75 * x - 0.43 + 0.62 * (f - 0.5)),
        );
        const filaments = 0.54 + 0.46 * noise(17 * u, 19 * v);
        const q = dens * (filaments * 0.6 + 0.4) * (0.87 + rand() * 0.32);
        map.data[k] = q * (31 + 115 * gas);
        map.data[k + 1] = q * (88 + 2 * gas);
        map.data[k + 2] = q * (139 - 66 * gas);
        map.data[k + 3] = 255;
      }
    g.putImageData(map, 0, 0);
    c.style.mixBlendMode = "screen";
  }

  function dimensions() {
    width = root.clientWidth;
    height = root.clientHeight;
    const d = Math.min(2, devicePixelRatio || 1);
    galaxy.width = width * d;
    galaxy.height = height * d;
    ctx.setTransform(d, 0, 0, d, 0, 0);
    let seed = 2175;
    const r = () => (seed = Math.imul(48271, seed) >>> 0) / 4294967296;
    stars = Array.from(
      { length: Math.min(5200, Math.round((width * height) / 280) + 610) },
      () => ({
        x: r() * 1.9 - 0.95,
        y: r() * 1.9 - 0.95,
        z: 0.24 + r() * 1.45,
        s: r() ** 4,
        a: r() * 6.28,
      }),
    );
    const h = rail.clientHeight,
      t = $(".track").clientWidth,
      dy = Math.min(width < 690 ? 14 : 44, h * 0.32),
      top = h * 0.25;
    $("#orbit").setAttribute(
      "d",
      "M0 " +
        (top + dy) +
        " Q " +
        width / 2 +
        " " +
        (top - dy) +
        " " +
        width +
        " " +
        (top + dy),
    );
    tabs.forEach((b, i) => {
      const a = [0.1, 0.3, 0.5, 0.716, 0.91][i],
        X = ((a - 0.5) * t) / width;
      b.style.setProperty("--px", a * 100 + "%");
      b.style.setProperty("--py", top + 4 * X * X * dy + "px");
    });
    draw(0);
    if (world === 1) renderEarth();
  }
  function draw(dt) {
    ctx.clearRect(0, 0, width, height);
    const cx = width * 0.54,
      cy = height * 0.42;
    ctx.lineWidth = 0.85;
    for (const pt of stars) {
      pt.z -= dt * (0.006 + warp * 1.65);
      if (pt.z < 0.19) pt.z += 1.5;
      const u = (pt.x * width + x * 3.5) / pt.z,
        v = (pt.y * height + y * 3.5) / pt.z;
      const px = cx + u,
        py = cy + v;
      if (px < 0 || py < 0 || px > width || py > height) continue;
      const size = Math.min(1.95, (0.56 + pt.s * 0.92) / pt.z);
      ctx.globalAlpha = Math.min(
        0.97,
        (0.46 + 0.48 * pt.s) *
          (0.88 + 0.18 * Math.sin(pt.a + time * 0.8)) *
          (1.6 - pt.z * 0.52),
      );
      const tint = pt.a < 1 ? "#ffd3a8" : pt.a < 3 ? "#a5c9ff" : "#fff";
      if (warp > 0.06) {
        ctx.beginPath();
        ctx.strokeStyle = tint;
        ctx.moveTo(px, py);
        ctx.lineTo(px - u * 0.065 * warp, py - v * 0.065 * warp);
        ctx.stroke();
      } else {
        ctx.fillStyle = tint;
        if (pt.s > 0.96) {
          ctx.beginPath();
          ctx.arc(px, py, size * 0.73, 0, Math.PI * 2);
          ctx.fill();
          ctx.globalAlpha *= 0.17;
          ctx.beginPath();
          ctx.arc(px, py, size * 2.2, 0, Math.PI * 2);
          ctx.fill();
        } else ctx.fillRect(px, py, size, size);
      }
    }
    ctx.globalAlpha = 1;
  }
  function move(now) {
    const dt = Math.min(0.05, (now - last) / 1000);
    if (dt < 0.026) {
      frame = requestAnimationFrame(move);
      return;
    }
    time += dt;
    last = now;
    warp = Math.max(0, warp - dt * 2.2);
    x += (tx - x) * 0.09;
    y += (ty - y) * 0.09;
    root.style.setProperty("--x", x.toFixed(2) + "px");
    root.style.setProperty("--y", y.toFixed(2) + "px");
    if (world !== 3) draw(dt);
    if (world === 1 && drag === null) {
      const toward = turn * 0.105;
      turn -= toward;
      angle += dt * (0.038 + velocity) + toward;
      velocity *= 0.94;
      if (turn > 0.001 || Math.abs(velocity) > 0.01 || now - earthClock > 62)
        renderEarth();
    }
    if (!paused && inView && !document.hidden)
      frame = requestAnimationFrame(move);
  }
  function motion(off) {
    paused = off;
    root.classList.toggle("paused", off);
    const el = $("#motion");
    accessible(el, paused ? "Resume motion" : "Pause motion");
    el.querySelector("path").setAttribute(
      "d",
      off ? "M6 4 19 12 6 20Z" : "M8 5v14m8-14v14",
    );
    cancelAnimationFrame(frame);
    warp = 0;
    if (off) {
      x = y = tx = ty = velocity = 0;
      root.style.setProperty("--x", "0px");
      root.style.setProperty("--y", "0px");
      if (breathing) guide(false);
      draw(0);
    } else if (inView && !document.hidden) frame = requestAnimationFrame(move);
  }
  $("#motion").onclick = () => motion(!paused);
  mq.addEventListener?.("change", () => motion(mq.matches));
  // Stop drawing when the reader has scrolled into the articles.
  function syncPlayback() {
    cancelAnimationFrame(frame);
    if (document.hidden || !inView) {
      guide(false);
      return;
    }
    if (!paused) frame = requestAnimationFrame(move);
  }
  document.addEventListener("visibilitychange", syncPlayback);
  if ("IntersectionObserver" in window) {
    new IntersectionObserver(([entry]) => {
      inView = entry.isIntersecting;
      syncPlayback();
    }).observe(root);
  }
  const fullscreen = $("#expand");
  if (document.fullscreenEnabled) {
    fullscreen.hidden = false;
    fullscreen.onclick = async () => {
      try {
        if (document.fullscreenElement) await document.exitFullscreen();
        else await document.documentElement.requestFullscreen();
      } catch {
        fullscreen.hidden = true;
      }
    };
    document.addEventListener("fullscreenchange", () => {
      accessible(
        fullscreen,
        document.fullscreenElement ? "Exit full screen" : "Full screen",
      );
      fullscreen
        .querySelector("path")
        .setAttribute(
          "d",
          document.fullscreenElement
            ? "M3 9h6V3m6 0v6h6m0 6h-6v6m-6 0v-6H3"
            : "M3 9V3h6m6 0h6v6m0 6v6h-6m-6 0H3v-6",
        );
    });
  }
  // The same equirectangular day and night textures used by EarthView.
  // Precompute a sphere's normals, lighting and coordinates once, then rotate its longitude.
  const globe = $("#earth"),
    gc = globe.getContext("2d"),
    pi = Math.PI;
  let mapDay,
    mapNight,
    atlasW,
    atlasH,
    earthClock = 0,
    earthData,
    started = false;
  function texture(src) {
    return new Promise((resolve, reject) => {
      const im = new Image();
      im.onload = () => {
        const cv = document.createElement("canvas");
        atlasW = cv.width = im.width;
        atlasH = cv.height = im.height;
        const c = cv.getContext("2d");
        c.drawImage(im, 0, 0);
        resolve(c.getImageData(0, 0, atlasW, atlasH).data);
      };
      im.onerror = reject;
      im.src = src;
    });
  }
  function setupGlobe() {
    if (started) return;
    started = true;
    Promise.all([
      texture(root.dataset.art + "earth-blue-marble.webp"),
      texture(root.dataset.art + "earth-night.webp"),
    ])
      .then(([day, night]) => {
        mapDay = day;
        mapNight = night;
        const N = (globe.width = Math.round(
          Math.min(800, Math.max(430, globe.clientWidth * 1.35)),
        ));
        globe.height = N;
        const count = N * N,
          uv = new Int32Array(count),
          illum = new Float32Array(count),
          city = new Float32Array(count),
          haze = new Float32Array(count);
        const out = gc.createImageData(N, N);
        const lat = 0.39;
        for (let j = 0; j < N; j++)
          for (let i = 0; i < N; i++) {
            const k = j * N + i,
              X = (2 * (i + 0.5)) / N - 1,
              Y = 1 - (2 * (j + 0.5)) / N,
              r = X * X + Y * Y;
            if (r > 1) {
              uv[k] = -1;
              continue;
            }
            const Z = Math.sqrt(1 - r),
              lit = X * 0.84 + Y * 0.46 + Z * 0.29;
            const lon = Math.atan2(X, Z * Math.cos(lat) - Y * Math.sin(lat)),
              phi = Math.asin(Y * Math.cos(lat) + Z * Math.sin(lat));
            const row = Math.min(
              atlasH - 1,
              Math.max(0, Math.floor((0.5 - phi / pi) * atlasH)),
            );
            uv[k] =
              row * atlasW +
              (Math.floor((lon / (2 * pi) + 0.5) * atlasW) % atlasW);
            illum[k] = 0.06 + 1.28 * Math.pow(Math.max(lit, 0), 0.52);
            city[k] = 1.12 * Math.min(1, Math.max(0, (0.07 - lit) * 9));
            haze[k] =
              Math.pow(1 - Z, 3.4) * (0.21 + Math.max(0, lit) * 1.1) +
              0.05 * Math.max(0, lit);
            out.data[4 * k + 3] = 255;
          }
        earthData = { out, uv, illum, city, haze, count };
        renderEarth();
      })
      .catch(() => {
        $("#rotate").hidden = true;
        globe.style.cursor = "auto";
      });
  }
  function renderEarth() {
    if (!earthData) return;
    earthClock = performance.now();
    const { out, uv, illum, city, haze, count } = earthData,
      buf = out.data;
    const off =
      ((Math.floor((angle / (2 * pi) - 0.286) * atlasW) % atlasW) + atlasW) %
      atlasW;
    for (let k = 0; k < count; k++) {
      const a = uv[k];
      if (a < 0) continue;
      const id = 4 * (a + off - ((a % atlasW) + off >= atlasW ? atlasW : 0)),
        idx = k * 4,
        l = illum[k],
        n = city[k],
        h = haze[k];
      buf[idx] = mapDay[id] * l + mapNight[id] * n + h * 105;
      buf[idx + 1] = mapDay[id + 1] * l + mapNight[id + 1] * n + h * 207;
      buf[idx + 2] = mapDay[id + 2] * l + mapNight[id + 2] * n + h * 357;
    }
    gc.putImageData(out, 0, 0);
  }
  $("#rotate").onclick = () => {
    if (paused) {
      angle += pi / 2;
      renderEarth();
    } else turn += pi / 2;
  };
  globe.onpointerdown = (e) => {
    e.stopPropagation();
    globe.setPointerCapture(e.pointerId);
    drag = e.clientX;
    velocity = turn = 0;
  };
  globe.onpointermove = (e) => {
    if (drag === null) return;
    let dx = ((e.clientX - drag) * -3) / globe.clientWidth;
    drag = e.clientX;
    angle += dx;
    velocity = paused ? 0 : Math.max(-3, Math.min(3, dx * 24));
    renderEarth();
  };
  globe.onlostpointercapture = () => {
    drag = null;
  };
  function wake() {
    const on = $("#game").classList.toggle("awake");
    $("#wake b").textContent = on ? "Return to orbit" : "Awaken Megabot";
    $("#wake").setAttribute("aria-expanded", String(on));
    speak(on ? "Megabot awakens" : "Mechatropolis");
    if (!paused) warp = 1;
  }
  $(".eye").onclick = $("#wake").onclick = wake;
  function cycle(items, selector, after) {
    const img = $(selector),
      src = img.src;
    let i = 0;
    return () => {
      i = (i + 1) % items.length;
      const [name, path] = items[i];
      img.src = path || src;
      img.alt = name;
      speak(name);
      after?.(name);
    };
  }
  $("#photoNext").onclick = cycle(
    [
      ["Redwood deck at a cabin beneath tall trees"],
      ["Arched redwood gate", root.dataset.art + "gate.webp"],
      ["Flagstone patio", root.dataset.art + "patio.webp"],
    ],
    "#photo",
  );
  $(".cover").onclick = $("#coverNext").onclick = cycle(
    [
      ["Echoes of Lumari"],
      ["Neon Horizons", root.dataset.art + "neon.jpg"],
      ["Grind", root.dataset.art + "grind.png"],
    ],
    "#album",
    (name) => ($("#release").textContent = name),
  );
  const aura = $(".aura");
  let breathing = false,
    timer;
  for (let i = 0; i < 28; i++) {
    let ring = document.createElement("i");
    ring.style.setProperty("--r", (360 * i) / 28 + "deg");
    aura.appendChild(ring);
  }
  function guide(on) {
    breathing = on;
    clearTimeout(timer);
    aura.classList.toggle("on", on && !paused && !mq.matches);
    $("#breathe b").textContent = on ? "End practice" : "Start breathing";
    accessible(aura, on ? "End practice" : "Start breathing guide");
    function cue(inhale) {
      if (!breathing) return;
      $(".aura span").textContent = inhale ? "Inhale" : "Exhale";
      timer = setTimeout(() => cue(!inhale), inhale ? 4000 : 6000);
    }
    if (on) cue(true);
    else $(".aura span").textContent = "Breathe";
  }
  aura.onclick = $("#breathe").onclick = () => guide(!breathing);
  function choose(idx, historyUpdate = true) {
    const i = (idx + panels.length) % panels.length;
    if (i !== world) {
      if (panels[world].contains(document.activeElement))
        tabs[i].focus({ preventScroll: true });
      guide(false);
      if (!paused) warp = 1;
      panels.forEach((p, j) => {
        p.inert = i !== j;
        p.classList.toggle("current", j === i);
        tabs[j].setAttribute("aria-current", String(j === i));
      });
      world = i;
      impression();
      root.dataset.world = panels[i].id;
      if (world === 1) setupGlobe();
      speak(
        panels[i].getAttribute("aria-label") +
          ", " +
          (i + 1) +
          " of " +
          panels.length,
      );
    }
    if (historyUpdate)
      try {
        history.replaceState(null, "", "#" + panels[i].id);
      } catch {}
  }
  // Only count the active scene. Hidden panels occupy the same viewport.
  const seenProjects = new Set();
  function impression() {
    const project = panels[world].dataset.orbitProject;
    if (!project || seenProjects.has(project) || document.hidden || !window.infinityGa ||
        typeof window.gtag !== "function") return;
    const box = root.getBoundingClientRect();
    if (box.bottom < box.height / 2 || box.top > innerHeight / 2) return;
    window.gtag("event", "project_impression", {
      project, placement: "homepage_hero", page_context: window.infinityGa.context
    });
    seenProjects.add(project);
  }
  window.addEventListener("load", impression);
  document.addEventListener("visibilitychange", impression);
  if ("IntersectionObserver" in window)
    new IntersectionObserver(impression, {threshold: 0.5}).observe(root);
  function fromHash() {
    const i = panels.findIndex((p) => p.id === location.hash.slice(1));
    if (i >= 0) choose(i, false);
  }
  window.addEventListener("hashchange", fromHash);
  $("#home").onclick = (e) => {
    e.preventDefault();
    if ($("#game").classList.contains("awake")) wake();
    choose(0);
  };
  $("#prev").onclick = () => choose(world - 1);
  $("#next").onclick = () => choose(world + 1);
  tabs.forEach((b, i) => (b.onclick = () => choose(i)));
  document.addEventListener("keydown", (e) => {
    if (e.metaKey || e.ctrlKey || e.altKey || e.shiftKey || e.defaultPrevented)
      return;
    if (e.target !== document.body && !root.contains(e.target)) return;
    if (root.getBoundingClientRect().bottom < window.innerHeight * 0.5) return;
    if (
      e.key === "Escape" &&
      world === 0 &&
      $("#game").classList.contains("awake")
    ) {
      wake();
      return;
    }
    const n = {
      ArrowLeft: world - 1,
      ArrowRight: world + 1,
    }[e.key];
    if (n === undefined) return;
    e.preventDefault();
    choose(n);
    if (tabs.includes(document.activeElement))
      tabs[world].focus({ preventScroll: true });
  });
  let start = null,
    suppress = 0;
  root.addEventListener("pointerdown", (e) => {
    if (e.isPrimary && e.button === 0 && !e.target.closest("nav,header,a"))
      start = [e.clientX, e.clientY, e.pointerId];
  });
  root.addEventListener("pointermove", (e) => {
    if (paused || e.pointerType !== "mouse" || drag !== null) return;
    tx = (0.5 - e.clientX / width) * 21;
    ty = (0.5 - e.clientY / height) * 16;
  });
  root.addEventListener("pointerleave", () => {
    tx = ty = 0;
  });
  root.addEventListener("pointercancel", () => (start = null));
  root.addEventListener("pointerup", (e) => {
    if (!start || e.pointerId !== start[2]) return;
    const dx = e.clientX - start[0],
      dy = e.clientY - start[1];
    start = null;
    if (Math.abs(dx) > Math.max(35, Math.abs(dy) * 1.4)) {
      suppress = performance.now() + 280;
      choose(world + (dx > 0 ? -1 : 1));
    }
  });
  root.addEventListener(
    "click",
    (e) => {
      if (e.detail && performance.now() < suppress) {
        e.preventDefault();
        e.stopPropagation();
      }
    },
    true,
  );
  // Vertical scrolling belongs to the page. Horizontal swipes and the
  // planet controls still change projects.
  window.addEventListener("resize", dimensions);
  dimensions();
  fromHash();
  motion(paused);
  requestAnimationFrame(clouds);
})();
