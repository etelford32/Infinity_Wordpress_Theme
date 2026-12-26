// Analytics uses the site's existing consent-aware tag. Do not start a tag,
// send another page_view, save identifiers or transmit archive search terms.
(() => {
  "use strict";
  if (!["elliottelford.com", "www.elliottelford.com"].includes(location.hostname)) return;
  const picks = document.getElementById("picks");
  const paths = document.querySelector(".paths");
  if (!picks || !paths) return;
  const links = [...picks.querySelectorAll("li a")];
  const seen = new Set();
  const clicked = new Set();
  const threshold = 0.5;
  const diagnostic = new URLSearchParams(location.search).get("orbit_check") === "1";
  const traffic = diagnostic ? "check" : window.infinityAutomated ? "automated" : "normal";
  const visible = () => document.visibilityState === "visible";
  const section = () => paths.querySelector("button[aria-pressed=true]")?.dataset.read || "featured";
  const send = (name, fields) => {
    if (typeof window.gtag !== "function" || !visible()) return false;
    window.gtag("event", name, {
      page_context: "home",
      ...fields,
      // Standard Data API dimensions work without GA4 admin custom definitions.
      content_type: "orbit_" + traffic,
      ...(diagnostic ? {page_title: "Homepage article check"} : {}),
    });
    return true;
  };

  function card(link, click = false) {
    const shown = links.filter(a => !a.closest("li").hidden);
    const slot = shown.indexOf(link) + 1;
    if (!slot) return;
    const slug = new URL(link.href).pathname.split("/").filter(Boolean).pop();
    const group = section();
    const key = group + "/" + slug;
    const fields = {
      article_slug: slug, home_section: group, home_slot: slot,
      content_id: slug, content_group: group + "/" + slot,
      // Redundant ID for properties that already have Placement registered.
      placement: "article/" + slug,
    };
    // A fast click may precede the observer callback. Count that proven
    // exposure once, and one click per card per section per page load.
    if (!seen.has(key) && send("home_article_view", fields)) seen.add(key);
    if (click && !clicked.has(key) && send("home_article_click", fields)) clicked.add(key);
  }

  const inView = new Set();
  let reached = false;
  function flush() {
    if (!visible()) return;
    for (const link of inView) {
      if (link.closest("li").hidden) continue;
      if (!reached) reached = send("home_writing_reach", {content_group: section()});
      card(link);
    }
  }
  // Re-observe after a topic switch even if the same card remains in view.
  // Ignore stale intersections queued before a layout change.
  let observer;
  function observe() {
    observer?.disconnect();
    inView.clear();
    if (!("IntersectionObserver" in window)) return;
    observer = new IntersectionObserver((entries, source) => {
      if (source !== observer) return;
      for (const entry of entries) {
        if (entry.isIntersecting && entry.intersectionRatio >= threshold) inView.add(entry.target);
        else inView.delete(entry.target);
      }
      flush();
    }, {threshold});
    for (const link of links) if (!link.closest("li").hidden) observer.observe(link);
  }
  for (const link of links) {
    link.addEventListener("click", () => card(link, true));
    link.addEventListener("auxclick", e => { if (e.button === 1) card(link, true); });
  }
  paths.addEventListener("click", e => {
    if (!e.target.closest("button")) return;
    send("home_topic_select", {content_group: section()});
    observe();
  });
  window.addEventListener("hashchange", observe);
  document.addEventListener("visibilitychange", flush);
  window.addEventListener("pageshow", flush);
  window.addEventListener("load", flush);
  document.addEventListener("cmplz_status_change", flush);
  let searched = false;
  document.getElementById("find")?.addEventListener("input", e => {
    if (!searched && e.target.value.trim()) searched = send("home_archive_search", {});
  });
  document.querySelector("#archive .journal-head a")?.addEventListener("click", () => {
    send("home_directory_click", {});
  });
  observe();
})();
