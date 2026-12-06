// ============================================================
//   WS CHECKER v2 | web_mpa.js (WebOnly)
//   Clean route & asset serving from index.html
// ============================================================

"use strict";

const fs = require("fs");
const path = require("path");

const TAB_TO_ROUTE = {
    "tab-dashboard": "/dashboard",
    "tab-check": "/checker",
    "tab-session": "/sessions",
    "tab-history": "/history",
    "tab-profile": "/profile",
    "tab-support": "/support",
    "tab-admin": "/admin",
};

const TITLES = {
    "tab-dashboard": "Dashboard",
    "tab-check": "Checker",
    "tab-session": "Sessions",
    "tab-history": "History",
    "tab-profile": "Account & API",
    "tab-support": "Support",
    "tab-admin": "Admin",
};

const ROUTE_TABLE = {
    "/": "tab-dashboard",
    "/login": null,
    "/signup": null,
    "/api": "tab-profile",
};
for (const [tab, route] of Object.entries(TAB_TO_ROUTE)) ROUTE_TABLE[route] = tab;

let cache = null;

function build() {
    if (cache) return cache;
    const src = fs.readFileSync(path.join(__dirname, "index.html"), "utf-8");

    const cssM = src.match(/<style>([\s\S]*?)<\/style>/);
    if (!cssM) throw new Error("[WebUI] <style> block not found in index.html");
    const css = cssM[1];
    let html = src.replace(cssM[0], '<link rel="stylesheet" href="/app.css">');

    const jsM = html.match(/<script>([\s\S]*?)<\/script>/);
    if (!jsM) throw new Error("[WebUI] main <script> block not found in index.html");
    const js = jsM[1];
    html = html.replace(jsM[0], '<script src="/app.js"></script>\n<!--PAGE_BOOT-->');

    for (const tab of Object.keys(TAB_TO_ROUTE)) {
        if (!html.includes(`id="${tab}"`)) {
            throw new Error("[WebUI] missing section in index.html: " + tab);
        }
    }

    cache = { html, css, js };
    console.log(`🧩 [WebUI] ${Object.keys(TAB_TO_ROUTE).length} views ready.`);
    return cache;
}

function page(tab, route) {
    const { html } = build();
    const title = (tab && TITLES[tab]) || (route === "/login" ? "Login" : route === "/signup" ? "Sign Up" : "WS CHECKER");
    const boot = `<script>window.PAGE_TAB=${tab ? `'${tab}'` : "null"};</script>`;
    return html
        .replace(/<title>.*?<\/title>/, `<title>${title} — WS CHECKER</title>`)
        .replace("<!--PAGE_BOOT-->", boot);
}

function routeList() {
    return Object.entries(ROUTE_TABLE).map(([p, tab]) => ({ path: p, tab }));
}

module.exports = {
    build,
    page,
    routeList,
    get css() { return build().css; },
    get js() { return build().js; },
    TAB_TO_ROUTE,
};
