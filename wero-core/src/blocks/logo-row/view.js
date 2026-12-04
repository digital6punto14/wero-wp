/* =========================================================
   Riga curva di loghi (port di TiltedGridHero dall'originale)
   Una riga di tessere scorre da destra a sinistra sull'interno di un
   cilindro; al centro è piatta, ai lati si piega e sfuma.
   In WordPress le tessere si generano nel browser dal logo del Partner
   (logo reso bianco + etichetta Business/Ricerca): basta caricare il logo.
   ========================================================= */
(function () {
  var SLICES = 16;
  var CAMERA = 1.6;
  var MAX_WIDTH = 55;
  var uid = 0;

  function arc(bend) { return (CAMERA - 1 + Math.cos(bend)) / (2 * CAMERA * Math.sin(bend)); }
  function r4(n) { return +n.toFixed(4); }

  function measure(width, height, tile, aspect, gap, bend) {
    var h = Math.min((tile / 100) * height, ((MAX_WIDTH / 100) * width) / aspect);
    var radius = width * arc(bend);
    if (!(h > 0) || !(radius > 0)) return { columns: 2, sweep: 0, unit: 0, limit: 0 };
    var deg = function (rad) { return (rad * 180) / Math.PI; };
    var unit = deg(h / radius);
    var pitch = (aspect + gap / 100) * unit;
    var limit = deg(bend) + (aspect * unit) / 2;
    var columns = Math.min(60, Math.max(2, Math.ceil((2 * limit) / pitch)));
    var sweep = r4((columns * pitch) / 2);
    return { columns: columns, sweep: sweep, unit: r4(unit), limit: r4(Math.min(sweep, limit)) };
  }

  function TiltedGrid(root, opts) {
    var o = Object.assign({ speed: 4, tileHeight: 26, aspectRatio: 16 / 9, gap: 6, axis: 56, curve: 80, fade: 12 }, opts);
    var images = o.images || [];
    var id = 'tg' + (++uid);
    var orbit = id + '-o', tileCls = id + '-t';
    var bend = (Math.min(85, Math.max(5, o.curve)) * Math.PI) / 180;
    var A = o.aspectRatio;

    // Misure in pixel dalla larghezza e altezza del contenitore (W, H), non in unità cqw/cqh:
    // così la riga funziona anche dove le unità dei container non esistono (Safari < 16, Chrome < 105).
    var W = 0, H = 0;
    var style = document.createElement('style');
    var band = document.createElement('div');
    band.className = 'tilted__band';
    band.setAttribute('aria-hidden', 'true');
    band.style.opacity = '0';
    root.append(style, band);

    // ogni lunghezza è un multiplo dell'altezza del tile
    function tileH() { return Math.min((o.tileHeight / 100) * H, ((MAX_WIDTH / A) / 100) * W); }
    function u(n) { return r4(n * tileH()) + 'px'; }
    var R = 100 * arc(bend);
    var radius = '0px';
    function turn(d) { return 'translateZ(' + radius + ') rotateY(' + r4(d) + 'deg) translateZ(-' + radius + ')'; }

    // precarica tutte le immagini
    images.forEach(function (im) { new Image().src = im.src; });

    var layout = null;
    var shown = {};

    function build(L) {
      radius = r4((R / 100) * W) + 'px';
      var hide = r4(((L.sweep - L.limit) / (2 * L.sweep || 1)) * 100);
      style.textContent =
        '@keyframes ' + orbit + '{' +
        'from{transform:' + turn(-L.sweep) + '}to{transform:' + turn(L.sweep) + '}' +
        '0%,' + hide + '%,' + (100 - hide) + '%,100%{visibility:hidden}' +
        (hide + 0.001) + '%,' + (100 - hide - 0.001) + '%{visibility:visible}}' +
        '@media(prefers-reduced-motion:reduce){.' + tileCls + '{animation-play-state:paused}}';

      var share = A / SLICES;
      var duration = L.columns * o.speed;
      var mask = 'linear-gradient(90deg,transparent,#000 ' + o.fade + '%,#000 ' + (100 - o.fade) + '%,transparent)';
      band.style.perspective = r4((R * CAMERA / 100) * W) + 'px';
      band.style.perspectiveOrigin = '50% ' + o.axis + '%';
      band.style.maskImage = mask;
      band.style.webkitMaskImage = mask;
      band.textContent = '';

      for (var t = 0; t < L.columns; t++) {
        (function (t) {
          var first = L.columns - 1 - t;
          var tile = document.createElement('div');
          tile.className = tileCls + ' tilted__tile';
          tile.style.left = 'calc(50% - ' + u(A / 2) + ')';
          tile.style.top = 'calc(' + o.axis + '% - ' + u(0.5) + ')';
          tile.style.width = u(A);
          tile.style.height = u(1);
          tile.style.animation = orbit + ' ' + duration + 's linear ' + (-t * o.speed) + 's infinite';

          var imgs = [];
          for (var k = 0; k < SLICES; k++) {
            var s = document.createElement('div');
            s.className = 'tilted__slice';
            if (k === 0) s.style.borderRadius = '12px 0 0 12px';
            if (k === SLICES - 1) s.style.borderRadius = '0 12px 12px 0';
            s.style.left = u((A - share) / 2);
            s.style.width = k === SLICES - 1 ? u(share) : 'calc(' + u(share) + ' + 1px)';
            s.style.height = u(1);
            s.style.transform = turn((A / 2 - (k + 0.5) * share) * L.unit);
            var img = document.createElement('img');
            img.draggable = false;
            img.alt = '';
            img.style.left = u(-k * share);
            img.style.width = u(A);
            img.style.height = u(1);
            s.appendChild(img);
            tile.appendChild(s);
            imgs.push(img);
          }
          function paint() {
            var im = images[(shown[t] != null ? shown[t] : first) % Math.max(images.length, 1)];
            if (!im) return;
            for (var i = 0; i < imgs.length; i++) if (imgs[i].src !== im.src) imgs[i].src = im.src;
          }
          paint();
          tile.addEventListener('animationiteration', function (e) {
            var lap = Math.round(e.elapsedTime / duration);
            var next = lap * L.columns + first;
            if (shown[t] !== next) { shown[t] = next; paint(); }
          });
          band.appendChild(tile);
        })(t);
      }
    }

    function resize(width, height) {
      width = Math.round(width); height = Math.round(height);
      if (!width || !height || (width === W && height === H)) return;
      W = width; H = height;
      layout = measure(W, H, o.tileHeight, A, o.gap, bend);
      build(layout);
      band.style.opacity = '1';
    }
    var ro = null, check = null;
    if (window.ResizeObserver) {
      ro = new ResizeObserver(function (entries) { var r = entries[0].contentRect; resize(r.width, r.height); });
      ro.observe(root);
    } else {
      check = function () { var r = root.getBoundingClientRect(); resize(r.width, r.height); };
      check();
      window.addEventListener('resize', check);
    }

    // fuori schermo: pausa le animazioni
    var io = new IntersectionObserver(function (en) {
      root.classList.toggle('is-paused', !en[0].isIntersecting);
      band.style.setProperty('--play', en[0].isIntersecting ? 'running' : 'paused');
      Array.prototype.forEach.call(band.children, function (c) { c.style.animationPlayState = en[0].isIntersecting ? '' : 'paused'; });
    });
    io.observe(root);

    return { destroy: function () { if (ro) ro.disconnect(); if (check) window.removeEventListener('resize', check); io.disconnect(); style.remove(); band.remove(); } };
  }

  /* ---- WordPress: tessere generate dal logo caricato (logo bianco + etichetta) ---- */
  var TILE_W = 640, TILE_H = 400, COLORS = { business: '#ff3f7a', ricerca: '#7b5cff' };
  function loadImg(src) {
    return new Promise(function (ok) { var i = new Image(); i.crossOrigin = 'anonymous'; i.onload = function () { ok(i); }; i.onerror = function () { ok(null); }; i.src = src; });
  }
  function makeTile(t, labels) {
    return loadImg(t.src).then(function (img) {
      var c = document.createElement('canvas'); c.width = TILE_W; c.height = TILE_H;
      var x = c.getContext('2d');
      var label = labels[t.type] || '';
      x.font = '700 18px "Space Grotesk", Arial, sans-serif';
      var w = Math.max(90, Math.ceil(x.measureText(label).width) + 40);
      x.fillStyle = COLORS[t.type] || COLORS.business;
      x.beginPath(); if (x.roundRect) x.roundRect(32, 32, w, 40, 20); else x.rect(32, 32, w, 40); x.fill();
      x.fillStyle = '#fff'; x.textAlign = 'center'; x.textBaseline = 'middle'; x.fillText(label, 32 + w / 2, 53);
      if (img) {
        var bw = 300, bh = 150, s = Math.min(bw / img.naturalWidth, bh / img.naturalHeight);
        var dw = img.naturalWidth * s, dh = img.naturalHeight * s;
        // Logo bianco: sagoma riempita di bianco con il canale alfa del logo.
        // (Non si usa ctx.filter: in Safari è disattivato di serie in tutte le versioni.)
        var m = document.createElement('canvas'); m.width = Math.max(1, Math.ceil(dw)); m.height = Math.max(1, Math.ceil(dh));
        var y = m.getContext('2d');
        y.drawImage(img, 0, 0, dw, dh);
        y.globalCompositeOperation = 'source-in';
        y.fillStyle = '#fff';
        y.fillRect(0, 0, m.width, m.height);
        x.drawImage(m, (TILE_W - dw) / 2, 130 + (bh - dh) / 2);
      }
      try { return { src: c.toDataURL('image/png'), alt: t.alt, type: t.type }; } catch (e) { return { src: t.src, alt: t.alt, type: t.type }; }
    });
  }
  function init(root) {
    var o; try { o = JSON.parse(root.dataset.options || '{}'); } catch (e) { return; }
    var block = root.closest('.wero-logo-row');
    var buttons = block ? Array.prototype.slice.call(block.querySelectorAll('.wero-logo-filter')) : [];
    var items = block ? Array.prototype.slice.call(block.querySelectorAll('.wero-logo-row__list li')) : [];
    var status = block && block.querySelector('.wero-logo-row__status');
    var all = [], grid = null, current = 'all';

    // Ricostruisce la riga con i soli loghi del tipo scelto ('all' = tutti).
    function show(type) {
      var list = type === 'all' ? all : all.filter(function (im) { return im.type === type; });
      if (!list.length) return;
      current = type;
      if (grid) grid.destroy();
      grid = TiltedGrid(root, { images: list, speed: o.speed, tileHeight: o.tileHeight, aspectRatio: o.aspectRatio, gap: o.gap, axis: o.axis, curve: o.curve, fade: o.fade });
      buttons.forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-filter') === type ? 'true' : 'false'); });
      items.forEach(function (li) { li.hidden = type !== 'all' && li.getAttribute('data-type') !== type; });
      if (status) status.textContent = list.length + ' ' + (list.length === 1 ? 'logo' : 'loghi');
    }
    buttons.forEach(function (b) {
      b.addEventListener('click', function () { var f = b.getAttribute('data-filter'); if (f !== current) show(f); });
    });

    var go = function () {
      Promise.all((o.tiles || []).map(function (t) { return makeTile(t, o.labels || {}); })).then(function (images) {
        all = images;
        show('all');
        if (status) status.textContent = '';
      });
    };
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(go); else go();
  }
  document.querySelectorAll('.wero-tilted').forEach(init);
})();
