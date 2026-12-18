import { AtriumIntegrationError as e } from "@refactor-circus/atrium";
import { createElementBlock as t, defineComponent as n, openBlock as r, toDisplayString as i } from "vue";
// src/components/HecklerLive.vue?vue&type=script&setup=true&lang.ts
var a = {
	role: "status",
	"aria-live": "polite",
	"aria-atomic": "true",
	class: "sr-only",
	"data-testid": "heckler-live"
}, o = /* @__PURE__ */ n({
	__name: "HecklerLive",
	props: { message: {} },
	setup(e) {
		return (n, o) => (r(), t("div", a, i(e.message), 1));
	}
}), s = {
	types: {
		bug: "Bug",
		idea: "Idea",
		question: "Question",
		praise: "Praise",
		other: "Other"
	},
	default_type: "other",
	message_min_length: 10,
	message_max_length: 5e3,
	attachments: !1,
	max_files: 3
};
function c(e) {
	let t = typeof e == "object" && e ? e : {}, n = (e, t) => typeof e == "number" && Number.isInteger(e) && e > 0 ? e : t, r = typeof t.types == "object" && t.types !== null && Object.keys(t.types).length > 0 ? t.types : s.types;
	return {
		types: r,
		default_type: typeof t.default_type == "string" && t.default_type in r ? t.default_type : Object.keys(r).includes(s.default_type) ? s.default_type : Object.keys(r)[0],
		message_min_length: n(t.message_min_length, s.message_min_length),
		message_max_length: n(t.message_max_length, s.message_max_length),
		attachments: t.attachments === !0,
		max_files: n(t.max_files, s.max_files)
	};
}
var l = [
	"received",
	"triaging",
	"awaiting_review",
	"flagged",
	"filing",
	"filed",
	"deferred",
	"failed",
	"dismissed",
	"resolved"
], u = [
	"low",
	"normal",
	"high",
	"urgent"
], d = [
	"awaiting_review",
	"flagged",
	"deferred",
	"failed"
], f = [
	"deferred",
	"failed",
	"triaging",
	"filing"
], p = [
	"received",
	"awaiting_review",
	"flagged",
	"deferred",
	"failed"
];
function m(e) {
	return `/heckler/reports/${encodeURIComponent(e)}`;
}
function h(e) {
	return typeof e.status == "string";
}
function g(e) {
	switch (e) {
		case "completed":
		case "filed":
		case "resolved": return "success";
		case "failed":
		case "flagged": return "error";
		case "awaiting_review":
		case "deferred":
		case "under_review": return "warning";
		case "in_progress":
		case "planned":
		case "triaging":
		case "filing": return "info";
		default: return "neutral";
	}
}
function _(t) {
	return t instanceof e ? t.status : null;
}
function v(t) {
	if (!(t instanceof e) || t.status !== 422) return {};
	let n = t.body?.errors;
	return typeof n == "object" && n ? n : {};
}
function y(e, t) {
	let n = v(e);
	return t === void 0 ? Object.values(n)[0]?.[0] ?? null : n[t]?.[0] ?? null;
}
function b(t) {
	if (!(t instanceof e)) return null;
	let n = t.body?.message;
	return typeof n == "string" && n !== "" ? n : null;
}
export { l as a, h as c, m as d, g as f, f as i, c as l, o as m, p as n, v as o, _ as p, u as r, y as s, d as t, b as u };
