import { d as e, l as t, m as n, o as r, p as i, u as a } from "./chunks/api-Cu6P92M9.js";
import { defineAtriumModule as o, integrationData as s, useAtriumIntegration as c, useAtriumScreen as l } from "@refactor-circus/atrium";
import { UAlert as u, UButton as ee, UCheckbox as te, UFormField as d, UInput as f, ULink as p, URadioGroup as m, UTextarea as h } from "@refactor-circus/atrium/ui";
import { computed as g, createBlock as _, createCommentVNode as v, createElementBlock as y, createElementVNode as b, createTextVNode as x, createVNode as S, defineComponent as C, isRef as w, openBlock as T, ref as E, shallowRef as D, toDisplayString as O, unref as k, withCtx as A, withModifiers as j } from "vue";
import { useI18n as M } from "vue-i18n";
import { useRoute as N } from "vue-router";
// src/components/HecklerSend.vue?vue&type=script&setup=true&lang.ts
var P = ["aria-label"], F = { class: "text-sm font-medium" }, I = { class: "text-sm text-muted" }, L = /* @__PURE__ */ C({
	__name: "HecklerSend",
	props: {
		data: {},
		settings: {}
	},
	setup(o, { expose: C }) {
		let { t: L } = M(), R = N(), { client: z } = c("heckler"), { data: B } = l("heckler.reports"), V = g(() => t(B.value?.data?.options)), H = g(() => Object.entries(V.value.types).map(([e, t]) => ({
			value: e,
			label: t
		}))), U = E(null), W = E(""), G = E(!1), K = D([]), q = E({}), J = E(!1), Y = D(null), X = E(null), Z = E(""), Q = g({
			get: () => U.value !== null && U.value in V.value.types ? U.value : V.value.default_type,
			set: (e) => {
				U.value = e;
			}
		});
		function ne(e) {
			K.value = [...e.target?.files ?? []];
		}
		function re() {
			let e = {};
			return W.value.trim().length < V.value.message_min_length ? e.message = L("heckler.send.message_short", { min: V.value.message_min_length }) : W.value.length > V.value.message_max_length && (e.message = L("heckler.send.message_long", { max: V.value.message_max_length })), V.value.attachments && K.value.length > V.value.max_files && (e.attachments = L("heckler.send.too_many_files", { max: V.value.max_files })), e;
		}
		function ie() {
			let e = {
				type: Q.value,
				message: W.value,
				contact_consent: G.value,
				page: R.path
			};
			if (!V.value.attachments || K.value.length === 0) return e;
			let t = new FormData();
			t.append("type", e.type), t.append("message", e.message), t.append("contact_consent", e.contact_consent ? "1" : "0"), t.append("page", e.page);
			for (let e of K.value) t.append("attachments[]", e);
			return t;
		}
		async function $() {
			if (Y.value = null, X.value = null, q.value = re(), Object.keys(q.value).length > 0) Z.value = L("heckler.send.failed");
			else if (!z) X.value = L("heckler.send.unavailable"), Z.value = X.value;
			else {
				J.value = !0, Z.value = L("heckler.send.sending");
				try {
					let e = ie(), t = s(await z.POST("/reports", {
						body: e,
						bodySerializer: e instanceof FormData ? (e) => e : void 0
					})).data;
					Y.value = t, W.value = "", G.value = !1, U.value = null, K.value = [], Z.value = L("heckler.send.sent", { reference: t.reference });
				} catch (e) {
					let t = i(e), n = Object.fromEntries(Object.entries(r(e)).map(([e, t]) => [e.replace(/\.\d+$/, ""), t[0] ?? ""]));
					q.value = n, X.value = t === 422 ? L("heckler.send.failed") : t === 429 ? L("heckler.send.throttled") : t === 403 ? a(e) ?? L("heckler.send.forbidden") : L("heckler.send.unavailable"), Z.value = X.value;
				} finally {
					J.value = !1;
				}
			}
		}
		return C({ send: $ }), (t, r) => {
			let i = m, a = d, o = h, s = te, c = f, l = u, g = p, C = ee;
			return T(), y("section", {
				class: "flex flex-col gap-3",
				"aria-label": k(L)("heckler.send.title"),
				"data-testid": "heckler-send"
			}, [
				b("div", null, [b("p", F, O(k(L)("heckler.send.title")), 1), b("p", I, O(k(L)("heckler.send.description")), 1)]),
				b("form", {
					class: "flex flex-col gap-4",
					novalidate: "",
					"data-testid": "heckler-send-form",
					onSubmit: j($, ["prevent"])
				}, [
					S(a, { error: k(q).type }, {
						default: A(() => [S(i, {
							modelValue: k(Q),
							"onUpdate:modelValue": r[0] ||= (e) => w(Q) ? Q.value = e : null,
							legend: k(L)("heckler.send.type"),
							items: k(H),
							orientation: "horizontal",
							ui: {
								fieldset: "flex-wrap gap-x-4 gap-y-2",
								item: "min-h-6 items-center",
								container: "h-6",
								base: "size-6"
							},
							"data-testid": "heckler-send-type"
						}, null, 8, [
							"modelValue",
							"legend",
							"items"
						])]),
						_: 1
					}, 8, ["error"]),
					S(a, {
						name: "message",
						label: k(L)("heckler.send.message"),
						help: k(q).message ? void 0 : k(L)("heckler.send.message_help", {
							min: k(V).message_min_length,
							max: k(V).message_max_length
						}),
						error: k(q).message,
						required: ""
					}, {
						default: A(() => [S(o, {
							modelValue: k(W),
							"onUpdate:modelValue": r[1] ||= (e) => w(W) ? W.value = e : null,
							rows: 4,
							autoresize: "",
							class: "w-full",
							"data-testid": "heckler-send-message"
						}, null, 8, ["modelValue"])]),
						_: 1
					}, 8, [
						"label",
						"help",
						"error"
					]),
					S(s, {
						modelValue: k(G),
						"onUpdate:modelValue": r[2] ||= (e) => w(G) ? G.value = e : null,
						label: k(L)("heckler.send.consent"),
						description: k(L)("heckler.send.consent_help"),
						ui: {
							container: "h-6",
							base: "size-6"
						},
						"data-testid": "heckler-send-consent"
					}, null, 8, [
						"modelValue",
						"label",
						"description"
					]),
					k(V).attachments ? (T(), _(a, {
						key: 0,
						name: "attachments",
						label: k(L)("heckler.send.screenshots"),
						help: k(q).attachments ? void 0 : k(L)("heckler.send.screenshots_help", { max: k(V).max_files }),
						error: k(q).attachments
					}, {
						default: A(() => [S(c, {
							type: "file",
							accept: "image/png,image/jpeg,image/webp",
							multiple: "",
							class: "w-full",
							"data-testid": "heckler-send-screenshots",
							onChange: ne
						})]),
						_: 1
					}, 8, [
						"label",
						"help",
						"error"
					])) : v("", !0),
					k(X) ? (T(), _(l, {
						key: 1,
						color: "error",
						variant: "subtle",
						icon: "i-lucide-circle-alert",
						title: k(X),
						"data-testid": "heckler-send-failed"
					}, null, 8, ["title"])) : v("", !0),
					k(Y) ? (T(), _(l, {
						key: 2,
						color: "success",
						variant: "subtle",
						icon: "i-lucide-circle-check",
						title: k(L)("heckler.send.sent", { reference: k(Y).reference }),
						"data-testid": "heckler-send-sent"
					}, {
						description: A(() => [S(g, {
							to: k(e)(k(Y).reference),
							class: "underline underline-offset-2",
							"data-testid": "heckler-send-view"
						}, {
							default: A(() => [x(O(k(L)("heckler.send.view", { reference: k(Y).reference })), 1)]),
							_: 1
						}, 8, ["to"])]),
						_: 1
					}, 8, ["title"])) : v("", !0),
					b("div", null, [S(C, {
						type: "submit",
						icon: "i-lucide-send",
						loading: k(J),
						"data-testid": "heckler-send-submit"
					}, {
						default: A(() => [x(O(k(L)("heckler.send.submit")), 1)]),
						_: 1
					}, 8, ["loading"])])
				], 32),
				S(n, { message: k(Z) }, null, 8, ["message"])
			], 8, P);
		};
	}
}), R = { heckler: {
	title: "Feedback",
	back: "Back to feedback",
	open: "Open",
	more: "More",
	none: "None",
	cancel: "Cancel",
	public_status: {
		received: "Received",
		under_review: "Under review",
		planned: "Planned",
		in_progress: "In progress",
		completed: "Completed",
		closed: "Closed"
	},
	status: {
		received: "Received",
		triaging: "Triaging",
		awaiting_review: "Awaiting review",
		flagged: "Flagged",
		filing: "Filing",
		filed: "Filed",
		deferred: "Deferred",
		failed: "Failed",
		dismissed: "Dismissed",
		resolved: "Resolved"
	},
	priority: {
		low: "Low",
		normal: "Normal",
		high: "High",
		urgent: "Urgent"
	},
	outcome: {
		new: "A new issue",
		duplicate: "A duplicate of an issue"
	},
	age: {
		hours: "{count} h",
		days: "{count} d"
	},
	overdue: "Overdue",
	inbox: {
		title: "Feedback inbox",
		description: "Every report sent, with what triage made of it. Approve, dismiss or retry what waits for you.",
		filters: "Filters",
		status: "Status",
		type: "Type",
		priority: "Priority",
		overdue_only: "Only overdue reports",
		any: "Any",
		reference: "Reference",
		summary: "Summary",
		age: "Age",
		select: "Select {reference}",
		select_all: "Select every report shown",
		selected: "{count} selected",
		approve_selected: "Approve selected",
		dismiss_selected: "Dismiss selected",
		approved: "Approved {count} report for filing. | Approved {count} reports for filing.",
		dismissed: "Dismissed {count} report. | Dismissed {count} reports.",
		partly: "{done} These could not be: {failed}.",
		empty: "No reports",
		empty_description: "Nothing matches these filters.",
		load_failed: "The reports could not be loaded."
	},
	mine: {
		title: "My reports",
		description: "What you sent, and where it stands.",
		empty: "You have not sent any feedback yet",
		empty_description: "Use the Send feedback widget to tell the team about a bug, an idea or a question.",
		sent: "Sent {when}"
	},
	report: {
		title: "Report {reference}",
		not_found: "Report not found",
		not_found_description: "It may have been deleted, or it is not one of yours.",
		load_failed: "The report could not be loaded.",
		message: "Your message",
		message_admin: "Message",
		type: "Type",
		status: "Status",
		internal_status: "Internal status",
		page: "Page",
		submitted: "Sent",
		note: "Note from the team",
		no_note: "No note yet.",
		attachments: "Screenshots",
		consent: "Tell me when the status of this report changes",
		consent_help: "We use your account's contact details only for these updates. You can turn them off at any time.",
		consent_on: "You will be told when the status changes.",
		consent_off: "You will not be told when the status changes.",
		consent_failed: "Your choice could not be saved.",
		triage: "Triage",
		suggested_type: "Suggested type",
		sentiment: "Sentiment",
		priority: "Priority",
		flag: "Flag",
		summary: "Summary",
		reasoning: "Reasoning",
		decision: "Decision",
		redactions: "Values redacted",
		attempts: "Attempts",
		last_error: "Last error",
		issue: "Issue",
		related: "Related issue",
		no_issue: "Not filed",
		reporter: "Reporter",
		age: "Age",
		actions: "Review",
		approve: "Approve",
		approve_title: "Approve {reference} for filing",
		approve_description: "Leave a field empty to keep what triage decided.",
		approved: "{reference} was approved and is being filed.",
		retry: "Retry",
		retried: "{reference} was sent back through the pipeline.",
		dismiss: "Dismiss",
		dismiss_title: "Dismiss {reference}",
		dismiss_description: "It will not be filed. The sender sees the public note, if you write one.",
		dismissed: "{reference} was dismissed.",
		reason: "Reason (kept internal)",
		public_note: "Public note to the sender",
		public_note_help: "At most 500 characters. The sender sees it with the status.",
		override_type: "Type",
		override_priority: "Priority",
		override_summary: "Summary",
		override_decision: "Decision",
		duplicate_of: "Duplicate of (issue key)",
		duplicate_of_help: "Required when the decision is a duplicate, for example PROJ-123.",
		keep: "Keep triage's",
		forbidden: "You may not review reports.",
		action_failed: "That did not work: {reason}"
	},
	send: {
		title: "Send feedback",
		description: "Tell the team about a bug, an idea or a question.",
		type: "What kind of feedback is it?",
		message: "Your message",
		message_help: "Between {min} and {max} characters. Say what you did, what you expected and what happened.",
		message_short: "Write at least {min} characters, so the team can act on it.",
		message_long: "Shorten your message to at most {max} characters.",
		consent: "Tell me when the status of this report changes",
		consent_help: "Optional. We use your account's contact details only for these updates, and you can turn them off on the report at any time.",
		screenshots: "Screenshots (optional)",
		screenshots_help: "Up to {max} PNG, JPEG or WebP images. Check that they show nothing private.",
		too_many_files: "Choose at most {max} screenshots.",
		submit: "Send feedback",
		sending: "Sending your feedback.",
		sent: "Thank you. Your feedback was sent as {reference}.",
		view: "View {reference}",
		failed: "Your feedback could not be sent. Check the fields marked and try again.",
		closed: "Sending feedback is turned off right now.",
		throttled: "You have sent a lot of feedback recently. Please try again in a minute.",
		forbidden: "You may not send feedback.",
		unavailable: "Feedback is not available."
	}
} }, z = [{
	path: "/heckler/reports/:report",
	name: "heckler-reports-report",
	component: () => import("./chunks/_report_-9ND1IiIF.js")
}, {
	path: "/heckler/reports",
	name: "heckler-reports",
	component: () => import("./chunks/reports-cNakLHTd.js")
}], B = {
	"heckler.reports": "heckler-reports",
	"heckler.report": "heckler-reports-report"
}, V = { "heckler.send": L }, H = o({
	key: "heckler",
	routes: z,
	screens: B,
	widgets: V,
	messages: { en: R }
});
export { H as default, B as screens, V as widgets };
