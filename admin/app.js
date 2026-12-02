(() => {
  "use strict";
  const boot = window.LA65 || {};
  const $ = (s) => document.querySelector(s);
  const $$ = (s) => [...document.querySelectorAll(s)];
  const esc = (s) => String(s == null ? "" : s).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
  const cop = (n) => "$" + Math.round(Number(n) || 0).toLocaleString("es-CO");
  const BASE = (boot.base || "").replace(/\/$/, "");
  const CSRF = boot.csrf || "";
  const API = "api.php";

  let catalogo = Array.isArray(boot.catalogo) ? boot.catalogo : [];
  let contenido = boot.contenido || {};
  let editingId = null;
  let pendingFile = null;
  let photoCleared = false;
  let saving = false;

  /* ---------- helpers ---------- */
  const mediaUrl = (m) => (!m ? "" : (/^https?:\/\//i.test(m) ? m : BASE + "/" + m.replace(/^\//, "")));

  let toastTimer = 0;
  function toast(msg, kind) {
    const t = $("#toast");
    t.textContent = msg;
    t.className = "toast show" + (kind ? " " + kind : "");
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { t.className = "toast"; }, 4200);
  }
  function setSaving(on, msg) {
    saving = on;
    if (msg) $("#loadingMsg").textContent = msg;
    $("#loading").hidden = !on;
  }
  function estClass(e) {
    return e === "Vendida" ? "off" : e === "Reservada" ? "warn" : "ok";
  }

  async function api(payload) {
    const res = await fetch(API, {
      method: "POST",
      headers: { "Content-Type": "application/json", "X-CSRF-Token": CSRF },
      body: JSON.stringify(payload),
    });
    if (res.status === 401) {
      location.href = "login.php";
      throw new Error("Sesión expirada.");
    }
    let data = null;
    try { data = await res.json(); } catch (e) {}
    if (!res.ok || !data || !data.ok) {
      throw new Error((data && data.error) || "No se pudo guardar (" + res.status + ").");
    }
    return data;
  }

  /* ---------- catálogo ---------- */
  function renderList() {
    const q = ($("#search").value || "").toLowerCase().trim();
    const rows = catalogo
      .map((m, i) => ({ m, i }))
      .filter(({ m }) => !q || ((m.ref || "") + " " + (m.modelo || "") + " " + (m.ciudad || "")).toLowerCase().includes(q));

    $("#count").textContent = catalogo.length + " moto" + (catalogo.length === 1 ? "" : "s");

    if (!rows.length) {
      $("#list").innerHTML = '<div class="empty">' +
        (catalogo.length ? "Sin resultados para esa búsqueda." : "Aún no hay motos. Agrega la primera con “+ Agregar moto”.") +
        "</div>";
      return;
    }

    $("#list").innerHTML = rows.map(({ m }) => {
      const sub = [m.modelo, m.anio, m.km ? m.km + " km" : null, m.ciudad].filter(Boolean).map(esc).join(" · ");
      return '<div class="item" data-id="' + esc(m.id) + '">' +
        '<div class="thumb">' + (m.media
          ? '<img src="' + esc(mediaUrl(m.media)) + '" alt="" loading="lazy" onerror="this.style.display=\'none\'">'
          : '<span>65</span>') + "</div>" +
        '<div class="info">' +
          "<b>" + esc(m.ref || "Sin nombre") + "</b>" +
          "<span>" + sub + "</span>" +
          '<span class="st ' + estClass(m.estado) + '">' + esc(m.estado || "Disponible") + "</span>" +
          '<span class="pr">' + (m.precio ? cop(m.precio) : "Consultar") + "</span>" +
        "</div>" +
        '<div class="ops">' +
          '<button class="btn ghost sm" data-act="up" title="Subir">↑</button>' +
          '<button class="btn ghost sm" data-act="down" title="Bajar">↓</button>' +
          '<button class="btn ghost sm" data-act="edit">Editar</button>' +
          '<button class="btn danger sm" data-act="del">Borrar</button>' +
        "</div>" +
      "</div>";
    }).join("");
  }

  async function persistCatalog(message) {
    const data = await api({ action: "save_catalog", catalogo });
    catalogo = Array.isArray(data.catalogo) ? data.catalogo : catalogo;
    renderList();
    toast(message || "Catálogo publicado.", "ok");
  }

  async function moveItem(from, to) {
    const [x] = catalogo.splice(from, 1);
    catalogo.splice(to, 0, x);
    renderList();
    setSaving(true, "Guardando orden…");
    try { await persistCatalog("Orden guardado."); }
    catch (e) { toast(e.message, "err"); await reloadCatalog(); }
    finally { setSaving(false); }
  }

  async function deleteItem(idx) {
    const m = catalogo[idx];
    if (!m) return;
    if (!confirm('¿Eliminar "' + (m.ref || "esta moto") + '" del catálogo?')) return;
    const backup = [...catalogo];
    catalogo.splice(idx, 1);
    renderList();
    setSaving(true, "Eliminando…");
    try { await persistCatalog("Moto eliminada y publicada."); }
    catch (e) { catalogo = backup; renderList(); toast(e.message, "err"); }
    finally { setSaving(false); }
  }

  async function reloadCatalog() {
    try {
      const r = await fetch("api.php?load=1", { cache: "no-store" });
      if (r.ok) {
        const j = await r.json();
        if (j && j.ok && Array.isArray(j.catalogo)) { catalogo = j.catalogo; renderList(); }
      }
    } catch (e) {}
  }

  /* ---------- editor ---------- */
  function showPreview(src) {
    const img = $("#previewImg"), empty = $("#previewEmpty");
    if (src) { img.src = src; img.hidden = false; empty.hidden = true; }
    else { img.removeAttribute("src"); img.hidden = true; empty.hidden = false; }
  }
  function openEditor(m) {
    editingId = m ? m.id : null;
    pendingFile = null;
    photoCleared = false;
    $("#edTitle").textContent = m ? "Editar moto" : "Agregar moto";
    $("#fRef").value = m ? m.ref || "" : "";
    $("#fModelo").value = m ? m.modelo || "" : "";
    $("#fAnio").value = m && m.anio ? m.anio : "";
    $("#fPrecio").value = m && m.precio ? m.precio : "";
    $("#fEstado").value = m && m.estado ? m.estado : "Disponible";
    $("#fKm").value = m && m.km ? m.km : "";
    $("#fCiudad").value = m ? m.ciudad || "" : "";
    showPreview(m && m.media ? mediaUrl(m.media) : "");
    $("#modal").hidden = false;
    document.body.style.overflow = "hidden";
    setTimeout(() => $("#fRef").focus(), 60);
  }
  function closeEditor() {
    $("#modal").hidden = true;
    document.body.style.overflow = "";
    editingId = null;
    pendingFile = null;
    photoCleared = false;
    $("#file").value = "";
  }

  function compressImage(file) {
    return new Promise((resolve) => {
      if (!file || !/^image\//.test(file.type)) return resolve(file);
      const url = URL.createObjectURL(file);
      const img = new Image();
      img.onload = () => {
        const max = 1600;
        const scale = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
        const w = Math.max(1, Math.round(img.naturalWidth * scale));
        const h = Math.max(1, Math.round(img.naturalHeight * scale));
        const c = document.createElement("canvas");
        c.width = w;
        c.height = h;
        const ctx = c.getContext("2d");
        ctx.fillStyle = "#fff";
        ctx.fillRect(0, 0, w, h);
        ctx.drawImage(img, 0, 0, w, h);
        URL.revokeObjectURL(url);
        c.toBlob((blob) => resolve(blob || file), "image/jpeg", 0.85);
      };
      img.onerror = () => { URL.revokeObjectURL(url); resolve(file); };
      img.src = url;
    });
  }

  async function uploadPhoto(file, ref) {    const fd = new FormData();
    fd.append("action", "upload");
    fd.append("ref", ref);
    fd.append("photo", file, file.name || "moto.jpg");
    const res = await fetch(API, {
      method: "POST",
      headers: { "X-CSRF-Token": CSRF },
      body: fd,
    });
    if (res.status === 401) { location.href = "login.php"; throw new Error("Sesión expirada."); }
    let data = null;
    try { data = await res.json(); } catch (e) {}
    if (!res.ok || !data || !data.ok) throw new Error((data && data.error) || "No se pudo subir la foto.");
    return data.path;
  }

  /* ---------- contenido ---------- */
  const CONT_FIELDS = [
    ["c_wa", "wa"], ["c_tel", "tel"], ["c_fb", "fb"], ["c_dir", "dir"],
    ["c_seguidores", "seguidores"], ["c_titulo1", "titulo1"], ["c_titulo2", "titulo2"],
    ["c_heroTexto", "heroTexto"], ["c_slogan", "slogan"],
  ];
  function fillContent() {
    CONT_FIELDS.forEach(([id, k]) => {
      const el = $("#" + id);
      if (el) el.value = contenido[k] != null ? contenido[k] : "";
    });
  }
  async function saveContent() {
    const c = {};
    CONT_FIELDS.forEach(([id, k]) => { c[k] = $("#" + id).value.trim(); });
    c.wa = c.wa.replace(/\D/g, "");
    if (!c.wa) { toast("El WhatsApp no puede quedar vacío.", "err"); return; }
    setSaving(true, "Publicando contenido…");
    try {
      const data = await api({ action: "save_content", contenido: c });
      contenido = data.contenido || c;
      fillContent();
      toast("Contenido publicado. Ya se ve en la web.", "ok");
    } catch (e) { toast(e.message, "err"); }
    finally { setSaving(false); }
  }

  /* ---------- cuenta ---------- */
  async function savePassword() {
    const current = $("#p_current").value;
    const n1 = $("#p_new").value;
    const n2 = $("#p_new2").value;
    if (!current) return toast("Escribe la contraseña actual.", "err");
    if (n1.length < 8) return toast("La nueva contraseña debe tener al menos 8 caracteres.", "err");
    if (n1 !== n2) return toast("Las contraseñas nuevas no coinciden.", "err");
    setSaving(true, "Cambiando contraseña…");
    try {
      await api({ action: "change_password", current, new: n1 });
      $("#p_current").value = $("#p_new").value = $("#p_new2").value = "";
      toast("Contraseña actualizada.", "ok");
    } catch (e) { toast(e.message, "err"); }
    finally { setSaving(false); }
  }

  /* ---------- eventos ---------- */
  $$(".tabs button").forEach((b) => b.addEventListener("click", () => {
    $$(".tabs button").forEach((x) => x.classList.toggle("on", x === b));
    $$(".tab").forEach((t) => t.classList.toggle("on", t.id === "tab-" + b.dataset.tab));
  }));

  $("#search").addEventListener("input", renderList);
  $("#addBtn").addEventListener("click", () => openEditor(null));
  $("#saveCont").addEventListener("click", saveContent);
  $("#savePass").addEventListener("click", savePassword);

  $("#backupBtn").addEventListener("click", () => {
    const blob = new Blob([JSON.stringify(catalogo, null, 2)], { type: "application/json" });
    const a = document.createElement("a");
    a.href = URL.createObjectURL(blob);
    a.download = "catalogo.json";
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 1500);
  });

  $("#list").addEventListener("click", async (e) => {
    const btn = e.target.closest("button[data-act]");
    if (!btn || saving) return;
    const wrap = btn.closest(".item");
    if (!wrap) return;
    const idx = catalogo.findIndex((m) => String(m.id) === wrap.dataset.id);
    if (idx < 0) return;
    const act = btn.dataset.act;
    if (act === "edit") openEditor(catalogo[idx]);
    else if (act === "del") await deleteItem(idx);
    else if (act === "up" && idx > 0) await moveItem(idx, idx - 1);
    else if (act === "down" && idx < catalogo.length - 1) await moveItem(idx, idx + 1);
  });

  $("#pickPhoto").addEventListener("click", () => $("#file").click());
  $("#clearPhoto").addEventListener("click", () => {
    pendingFile = null;
    photoCleared = true;
    showPreview("");
    $("#file").value = "";
  });
  $("#file").addEventListener("change", (e) => {
    const f = e.target.files && e.target.files[0];
    if (!f) return;
    pendingFile = f;
    photoCleared = false;
    showPreview(URL.createObjectURL(f));
    toast("Foto lista para subir.", "ok");
    e.target.value = "";
  });

  $("#cancelEdit").addEventListener("click", closeEditor);
  $("#modal").addEventListener("click", (e) => { if (e.target === $("#modal")) closeEditor(); });
  addEventListener("keydown", (e) => { if (e.key === "Escape" && !$("#modal").hidden) closeEditor(); });

  $("#editor").addEventListener("submit", async (e) => {
    e.preventDefault();
    if (saving) return;
    const existing = editingId ? catalogo.find((x) => x.id === editingId) : null;
    const m = {
      id: editingId || ("m_" + Date.now()),
      ref: $("#fRef").value.trim(),
      modelo: $("#fModelo").value.trim(),
      anio: Number($("#fAnio").value) || "",
      precio: Number($("#fPrecio").value) || 0,
      estado: $("#fEstado").value || "Disponible",
      media: photoCleared ? "" : (existing && existing.media) || "",
      km: $("#fKm").value.trim(),
      ciudad: $("#fCiudad").value.trim(),
    };
    if (!m.ref) { toast("Falta la marca y referencia.", "err"); return; }

    if (pendingFile) {
      setSaving(true, "Optimizando foto…");
      try {
        const blob = await compressImage(pendingFile);
        $("#loadingMsg").textContent = "Subiendo foto…";
        m.media = await uploadPhoto(blob, m.ref);
      }
      catch (err) { setSaving(false); toast(err.message, "err"); return; }
    }

    if (editingId) {
      const i = catalogo.findIndex((x) => x.id === editingId);
      if (i >= 0) catalogo[i] = m; else catalogo.push(m);
    } else {
      catalogo.push(m);
    }
    renderList();
    setSaving(true, "Publicando catálogo…");
    try {
      await persistCatalog((editingId ? "Moto actualizada" : "Moto agregada") + " y publicada.");
      closeEditor();
    } catch (err) {
      toast(err.message, "err");
      await reloadCatalog();
    }
    finally { setSaving(false); }
  });

  /* ---------- init ---------- */
  renderList();
  fillContent();
})();
