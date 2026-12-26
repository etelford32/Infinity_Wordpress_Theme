// Use the existing tag only on the production domain. No private preview events,
// analytics setup, storage, search strings or campaign parameters.
(() => {
  if (
    !["elliottelford.com", "www.elliottelford.com"].includes(location.hostname)
  )
    return;
  const links = document.querySelectorAll("#picks li a");
  const seen = new Set();
  const send = (name, link) => {
    if (
      typeof window.gtag !== "function" ||
      document.visibilityState !== "visible"
    )
      return false;
    const active =
      document.querySelector(".paths button[aria-pressed=true]")?.dataset
        .read || "featured";
    const visible = [...links].filter((a) => !a.closest("li").hidden);
    const index = visible.indexOf(link);
    if (index < 0) return false;
    const article = new URL(link.href).pathname.split("/")[1];
    const key = active + "/" + article;
    if (name === "home_article_view" && seen.has(key)) return true;
    window.gtag("event", name, {
      article_slug: article,
      home_section: active,
      home_slot: index + 1,
    });
    if (name === "home_article_view") seen.add(key);
    return true;
  };
  const observer =
    "IntersectionObserver" in window &&
    new IntersectionObserver(
      (entries) => {
        for (const e of entries)
          if (e.isIntersecting && e.intersectionRatio >= 0.5)
            send("home_article_view", e.target);
      },
      { threshold: 0.5 },
    );
  for (const link of links) {
    if (observer) observer.observe(link);
    link.addEventListener("click", () => send("home_article_click", link));
    link.addEventListener("auxclick", (e) => {
      if (e.button === 1) send("home_article_click", link);
    });
  }
})();
