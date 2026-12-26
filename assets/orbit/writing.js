(() => {
  "use strict";
  const get = (id) => document.getElementById(id);
  const picks = get("picks");
  const paths = document.querySelector(".paths");
  const buttons = Array.from(paths.querySelectorAll("button"));
  const pathHash = (topic) =>
    topic ? "#read-" + topic.toLowerCase().replace(/ /g, "-") : "#writing";
  function selectPath(button) {
    const topic = button.dataset.read;
    buttons.forEach((b) =>
      b.setAttribute("aria-pressed", String(b === button)),
    );
    picks.classList.toggle("paired", !!topic);
    let count = 0;
    for (const item of picks.children) {
      item.hidden = topic
        ? item.dataset.read !== topic
        : item.hasAttribute("data-extra");
      if (!item.hidden) count++;
    }
    picks.classList.toggle("collection", !!topic && count > 2);
    picks.classList.toggle("trio", !!topic && count === 3);
    get("path-status").textContent =
      count + (topic ? " picks for " + topic : " picks across all topics");
  }
  paths.hidden = false;
  for (const button of buttons) {
    button.addEventListener("click", () => {
      selectPath(button);
      try {
        history.replaceState(history.state, "", pathHash(button.dataset.read));
      } catch {}
    });
  }
  function openPath() {
    const button = buttons.find(
      (b) => pathHash(b.dataset.read) === location.hash,
    );
    if (!button) return;
    selectPath(button);
    if (button.dataset.read)
      get("writing").scrollIntoView({ behavior: "instant" });
  }
  openPath();
  window.addEventListener("hashchange", openPath);

  // Keep the static article links available if the full index did not load.
  const index = get("orbit-index");
  if (!index) return;
  const postIndex = JSON.parse(index.textContent);
  if (!postIndex.length) return;
  const articleList = get("articles");
  const topics = get("topics");
  const query = get("find");
  const clear = get("clear");
  const feature = document.querySelector(".feature");
  const pager = document.querySelector(".archive-end");
  const pageSize = 7;
  let page = 0;
  const normalize = (s) =>
    s
      .normalize("NFD")
      .replace(/[\u0300-\u036f]/g, "")
      .toLowerCase()
      .replace(/['’]/g, "")
      .replace(/[^\p{L}\p{N}]+/gu, " ")
      .trim();
  const dates = new Intl.DateTimeFormat("en-US", {
    month: "short",
    day: "numeric",
    year: "numeric",
    timeZone: "UTC",
  });

  const titles = new Map(
    Array.from(picks.querySelectorAll("a"), (a) => [
      a.href,
      a.querySelector("h3").textContent,
    ]),
  );
  const records = postIndex.map(([href, title, date, tags, keywords]) => {

    const override = titles.get(href) || "";
    const extra =
      (tags.includes("Game dev") ? " ETU game development" : "") +
      (tags.includes("Physics") ? " space" : "") +
      (tags.includes("Travel") || tags.includes("Landscaping")
        ? " outdoors"
        : "");
    return {
      href,
      title,
      date,
      tags,
      text: normalize(
        [title, tags.join(" "), keywords, date, override, extra].join(
          " ",
        ),
      ),
    };
  });
  const rowTemplate = get("orbit-row").content.querySelector("li");
  function makeRow(entry) {
    const row = rowTemplate.cloneNode(true);
    const topic = topics.value || entry.tags[0];
    row.dataset.topic = topic;
    row.querySelector(".subject").textContent = topic;
    row.querySelector("a").href = entry.href;
    row.querySelector(".article-title").textContent = entry.title;
    const time = row.querySelector("time");
    time.dateTime = entry.date;
    time.textContent = dates.format(new Date(entry.date + "T00:00:00Z"));
    return row;
  }
  function render() {
    const words = normalize(query.value).split(" ").filter(Boolean);
    const matches = records.filter(
      (post) =>
        (!topics.value || post.tags.includes(topics.value)) &&
        words.every((term) => post.text.includes(term)),
    );
    const total = matches.length;
    const pages = Math.ceil(total / pageSize);
    page = Math.max(0, Math.min(page, pages - 1));
    const start = page * pageSize;
    const entries = matches.slice(start, start + pageSize);
    const filtered = !!(topics.value || query.value.trim());
    if (feature) {
      feature.hidden = filtered || page !== 0 || feature.href !== entries[0]?.href;
    }
    if (feature && !feature.hidden) entries.shift();
    articleList.replaceChildren(...entries.map(makeRow));
    articleList.hidden = !entries.length;
    get("results").textContent =
      total === 1
        ? "1 post"
        : total
          ? start +
            1 +
            "–" +
            Math.min(start + pageSize, total) +
            " of " +
            total +
            " posts · Newest first"
          : "No matches. Try another title or topic.";
    clear.hidden = !filtered;
    pager.hidden = pages < 2;
    get("back").disabled = page === 0;
    get("forward").disabled = page + 1 >= pages;
    get("pages").textContent = page + 1 + " / " + pages;
  }
  function newSearch() {
    page = 0;
    render();
  }
  function reset() {
    query.value = "";
    topics.value = "";
    newSearch();
  }
  function changePage(delta) {
    page += delta;
    render();
    const link = !feature || feature.hidden ? articleList.querySelector("a") : feature;
    link?.focus({ preventScroll: true });
    get("archive").scrollIntoView({ block: "start", behavior: "instant" });
  }
  get("back").addEventListener("click", () => changePage(-1));
  get("forward").addEventListener("click", () => changePage(1));
  query.addEventListener("input", newSearch);
  topics.addEventListener("change", newSearch);
  clear.addEventListener("click", () => {
    reset();
    query.focus({ preventScroll: true });
  });
  get("skip-latest").addEventListener("click", reset);
  get("find-link").hidden = false;
  document.querySelector(".lookup").hidden = false;
  document.querySelector(".matches").hidden = false;
  render();
  if (location.hash === "#find") query.scrollIntoView({ behavior: "instant" });
})();
