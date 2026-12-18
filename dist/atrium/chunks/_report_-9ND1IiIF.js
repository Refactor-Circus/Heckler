import { c as e, f as t, i as ee, l as n, m as te, n as ne, p as r, r as i, s as a, t as re, u as ie } from "./api-Cu6P92M9.js";
import { AtriumDetails as ae, AtriumIntegrationScreen as oe, AtriumLink as se, AtriumNoAccess as ce, AtriumPageHeader as le, AtriumSelect as ue, integrationData as o, useAtriumIntegration as de, useAtriumScreen as s, useHead as c } from "@refactor-circus/atrium";
import { UAlert as fe, UBadge as pe, UButton as me, UCard as he, UCheckbox as ge, UDashboardNavbar as _e, UDashboardPanel as ve, UEmpty as ye, UFormField as be, UInput as xe, UModal as Se, USkeleton as Ce, UTextarea as we } from "@refactor-circus/atrium/ui";
import { Fragment as l, computed as u, createBlock as d, createCommentVNode as f, createElementBlock as p, createElementVNode as m, createTextVNode as h, createVNode as g, defineComponent as _, isRef as Te, openBlock as v, reactive as y, ref as b, renderList as Ee, shallowRef as x, toDisplayString as S, unref as C, watch as w, withCtx as T, withModifiers as E } from "vue";
import { useI18n as D } from "vue-i18n";
import { useRoute as O } from "vue-router";
// src/pages/reports/[report].vue?vue&type=script&setup=true&lang.ts
var De = {
	class: "space-y-4",
	"data-testid": "heckler-report-page"
}, Oe = { class: "font-medium" }, ke = {
	class: "mt-2 whitespace-pre-wrap break-words",
	"data-testid": "heckler-report-message"
}, Ae = {
	key: 0,
	class: "mt-4"
}, je = { class: "text-sm font-medium" }, Me = {
	class: "mt-1 text-sm",
	"data-testid": "heckler-report-attachments"
}, Ne = { class: "font-medium" }, Pe = {
	class: "mt-2 whitespace-pre-wrap break-words",
	"data-testid": "heckler-report-note"
}, Fe = {
	key: 0,
	class: "mt-2 text-sm text-error",
	"data-testid": "heckler-report-consent-error"
}, Ie = { class: "font-medium" }, Le = {
	key: 0,
	class: "mt-2"
}, Re = { class: "font-medium" }, ze = { class: "mt-2" }, Be = {
	key: 1,
	"data-testid": "heckler-report-issue-key"
}, Ve = {
	key: 2,
	class: "text-muted"
}, He = {
	key: 0,
	class: "mt-1 text-sm"
}, Ue = { class: "font-medium" }, We = { class: "mt-3 flex flex-wrap gap-3" }, Ge = { class: "flex flex-wrap items-start gap-3" }, k = /* @__PURE__ */ _({
	__name: "[report]",
	setup(_, { expose: k }) {
		let A = O(), { t: j, locale: M } = D(), { client: N } = de("heckler"), { data: Ke } = s("heckler.reports"), P = u(() => n(Ke.value?.data?.options)), F = u(() => String(A.params.report)), I = x(null), L = x(null), R = b(!0), z = b(""), B = b(null), V = b(!1), H = b(null), U = b(!1), W = y({
			type: "",
			priority: "",
			summary: "",
			decision: "",
			duplicate_of: "",
			public_note: ""
		}), G = b({}), K = b(!1), q = y({
			reason: "",
			public_note: ""
		}), J = b({}), qe = u(() => r(L.value)), Y = u(() => I.value !== null && e(I.value)), X = u(() => j("heckler.report.title", { reference: F.value })), Je = u(() => Object.entries(P.value.types).map(([e, t]) => ({
			value: e,
			label: t
		}))), Ye = u(() => i.map((e) => ({
			value: e,
			label: j(`heckler.priority.${e}`)
		}))), Xe = u(() => ["new", "duplicate"].map((e) => ({
			value: e,
			label: j(`heckler.outcome.${e}`)
		}))), Ze = (e) => e ? P.value.types[e] ?? e : j("heckler.none"), Qe = (e) => e ? new Date(e).toLocaleString(M.value) : j("heckler.none"), $e = u(() => {
			let e = I.value;
			return e === null ? [] : [
				{
					key: "type",
					label: j("heckler.report.type"),
					value: Ze(e.type)
				},
				{
					key: "public_status",
					label: j("heckler.report.status"),
					value: j(`heckler.public_status.${e.public_status}`)
				},
				{
					key: "submitted",
					label: j("heckler.report.submitted"),
					value: Qe(e.submitted_at)
				},
				{
					key: "page",
					label: j("heckler.report.page"),
					value: e.page ?? j("heckler.none"),
					mono: !0
				}
			];
		}), et = u(() => {
			let e = I.value;
			if (e === null || !Y.value) return [];
			let t = e.decision;
			return [
				{
					key: "status",
					label: j("heckler.report.internal_status"),
					value: j(`heckler.status.${e.status}`)
				},
				{
					key: "age",
					label: j("heckler.report.age"),
					value: e.age_hours === void 0 ? "" : e.age_hours < 48 ? j("heckler.age.hours", { count: e.age_hours }) : j("heckler.age.days", { count: Math.floor(e.age_hours / 24) })
				},
				{
					key: "suggested_type",
					label: j("heckler.report.suggested_type"),
					value: Ze(e.suggested_type)
				},
				{
					key: "priority",
					label: j("heckler.report.priority"),
					value: e.priority ? j(`heckler.priority.${e.priority}`) : j("heckler.none")
				},
				{
					key: "sentiment",
					label: j("heckler.report.sentiment"),
					value: e.sentiment ?? j("heckler.none")
				},
				{
					key: "flag",
					label: j("heckler.report.flag"),
					value: e.flag ?? j("heckler.none")
				},
				{
					key: "decision",
					label: j("heckler.report.decision"),
					value: t?.outcome ? `${j(`heckler.outcome.${t.outcome}`)}${t.duplicate_of ? ` ${t.duplicate_of}` : ""}${t.by ? ` (${t.by})` : ""}` : j("heckler.none")
				},
				{
					key: "redactions",
					label: j("heckler.report.redactions"),
					value: String(e.redactions ?? 0)
				},
				{
					key: "attempts",
					label: j("heckler.report.attempts"),
					value: String(e.attempts ?? 0)
				},
				{
					key: "summary",
					label: j("heckler.report.summary"),
					value: e.summary ?? j("heckler.none"),
					wide: !0
				},
				{
					key: "reasoning",
					label: j("heckler.report.reasoning"),
					value: e.reasoning ?? j("heckler.none"),
					wide: !0
				},
				...e.last_error ? [{
					key: "last_error",
					label: j("heckler.report.last_error"),
					value: e.last_error,
					wide: !0,
					mono: !0
				}] : []
			];
		});
		async function Z() {
			if (N) {
				R.value = !0, L.value = null;
				try {
					I.value = o(await N.GET("/reports/{report}", { params: { path: { report: F.value } } })).data;
				} catch (e) {
					I.value = null, L.value = e;
				} finally {
					R.value = !1;
				}
			}
		}
		function Q(e, t) {
			B.value = {
				color: e,
				text: t
			}, z.value = t;
		}
		function $(e) {
			return r(e) === 403 ? j("heckler.report.forbidden") : j("heckler.report.action_failed", { reason: a(e) ?? ie(e) ?? String(r(e) ?? "") });
		}
		async function tt(e) {
			if (N && I.value !== null) {
				H.value = null;
				try {
					I.value = o(await N.PATCH("/reports/{report}/consent", {
						params: { path: { report: F.value } },
						body: { contact_consent: e === !0 }
					})).data, z.value = I.value.contact_consent ? j("heckler.report.consent_on") : j("heckler.report.consent_off");
				} catch (e) {
					H.value = a(e, "contact_consent") ?? j("heckler.report.consent_failed"), z.value = H.value;
				}
			}
		}
		function nt() {
			return Object.fromEntries(Object.entries(W).map(([e, t]) => [e, t.trim()]).filter(([, e]) => e !== ""));
		}
		async function rt() {
			if (N) {
				V.value = !0, G.value = {};
				try {
					I.value = o(await N.POST("/reports/{report}/approve", {
						params: { path: { report: F.value } },
						body: nt()
					})).data, U.value = !1, Object.assign(W, {
						type: "",
						priority: "",
						summary: "",
						decision: "",
						duplicate_of: "",
						public_note: ""
					}), Q("success", j("heckler.report.approved", { reference: F.value }));
				} catch (e) {
					r(e) === 422 && (G.value = Object.fromEntries(Object.keys(W).map((t) => [t, a(e, t) ?? ""]).filter(([, e]) => e !== ""))), Object.keys(G.value).length === 0 ? (U.value = !1, Q("error", $(e))) : z.value = Object.values(G.value)[0];
				} finally {
					V.value = !1;
				}
			}
		}
		async function it() {
			if (N) {
				V.value = !0;
				try {
					I.value = o(await N.POST("/reports/{report}/retry", { params: { path: { report: F.value } } })).data, Q("success", j("heckler.report.retried", { reference: F.value }));
				} catch (e) {
					Q("error", $(e));
				} finally {
					V.value = !1;
				}
			}
		}
		async function at() {
			if (!N) return;
			V.value = !0, J.value = {};
			let e = Object.fromEntries(Object.entries(q).map(([e, t]) => [e, t.trim()]).filter(([, e]) => e !== ""));
			try {
				I.value = o(await N.POST("/reports/{report}/dismiss", {
					params: { path: { report: F.value } },
					body: e
				})).data, K.value = !1, Object.assign(q, {
					reason: "",
					public_note: ""
				}), Q("success", j("heckler.report.dismissed", { reference: F.value }));
			} catch (e) {
				r(e) === 422 && (J.value = Object.fromEntries(["reason", "public_note"].map((t) => [t, a(e, t) ?? ""]).filter(([, e]) => e !== ""))), Object.keys(J.value).length === 0 ? (K.value = !1, Q("error", $(e))) : z.value = Object.values(J.value)[0];
			} finally {
				V.value = !1;
			}
		}
		return w(F, () => void Z(), { immediate: !0 }), c({ title: () => X.value }), k({ load: Z }), (e, n) => {
			let r = me, i = _e, a = ce, ie = ye, o = fe, de = Ce, s = pe, c = le, u = ae, _ = he, y = ge, b = se, x = ue, w = be, D = xe, O = we, k = Se, A = oe, M = ve;
			return v(), d(M, null, {
				header: T(() => [g(i, { title: C(X) }, {
					leading: T(() => [g(r, {
						to: "/heckler/reports",
						icon: "i-lucide-arrow-left",
						color: "neutral",
						variant: "ghost",
						"aria-label": C(j)("heckler.back"),
						"data-testid": "heckler-report-back"
					}, null, 8, ["aria-label"])]),
					_: 1
				}, 8, ["title"])]),
				body: T(() => [g(A, {
					"screen-key": "heckler.report",
					record: C(F)
				}, {
					default: T(() => [m("div", De, [g(te, { message: C(z) }, null, 8, ["message"]), C(qe) === 403 ? (v(), d(a, { key: 0 })) : C(qe) === 404 ? (v(), d(ie, {
						key: 1,
						icon: "i-lucide-message-square-x",
						title: C(j)("heckler.report.not_found"),
						description: C(j)("heckler.report.not_found_description"),
						"data-testid": "heckler-report-missing"
					}, null, 8, ["title", "description"])) : C(L) ? (v(), d(o, {
						key: 2,
						color: "error",
						icon: "i-lucide-circle-alert",
						title: C(j)("heckler.report.load_failed"),
						"data-testid": "heckler-report-failed"
					}, null, 8, ["title"])) : C(R) && !C(I) ? (v(), d(de, {
						key: 3,
						class: "h-24"
					})) : C(I) ? (v(), p(l, { key: 4 }, [
						g(c, {
							title: C(X),
							"data-testid": "heckler-report-header"
						}, {
							title: T(() => [g(s, {
								color: C(t)(C(I).public_status),
								variant: "subtle",
								label: C(j)(`heckler.public_status.${C(I).public_status}`),
								"data-testid": "heckler-report-status"
							}, null, 8, ["color", "label"])]),
							_: 1
						}, 8, ["title"]),
						C(B) ? (v(), d(o, {
							key: 0,
							color: C(B).color,
							variant: "subtle",
							title: C(B).text,
							"data-testid": "heckler-report-outcome"
						}, null, 8, ["color", "title"])) : f("", !0),
						g(_, null, {
							default: T(() => [
								m("h2", Oe, S(C(Y) ? C(j)("heckler.report.message_admin") : C(j)("heckler.report.message")), 1),
								m("p", ke, S(C(I).message), 1),
								g(u, {
									class: "mt-4",
									items: C($e),
									columns: 2
								}, null, 8, ["items"]),
								C(I).attachments.length > 0 ? (v(), p("div", Ae, [m("h3", je, S(C(j)("heckler.report.attachments")), 1), m("ul", Me, [(v(!0), p(l, null, Ee(C(I).attachments, (e) => (v(), p("li", { key: e.id }, S(e.name), 1))), 128))])])) : f("", !0)
							]),
							_: 1
						}),
						g(_, null, {
							default: T(() => [m("h2", Ne, S(C(j)("heckler.report.note")), 1), m("p", Pe, S(C(I).public_note ?? C(j)("heckler.report.no_note")), 1)]),
							_: 1
						}),
						C(Y) ? f("", !0) : (v(), d(_, {
							key: 1,
							"data-testid": "heckler-report-consent-card"
						}, {
							default: T(() => [g(y, {
								"model-value": C(I).contact_consent,
								label: C(j)("heckler.report.consent"),
								description: C(j)("heckler.report.consent_help"),
								ui: {
									container: "h-6",
									base: "size-6"
								},
								"data-testid": "heckler-report-consent",
								"onUpdate:modelValue": tt
							}, null, 8, [
								"model-value",
								"label",
								"description"
							]), C(H) ? (v(), p("p", Fe, S(C(H)), 1)) : f("", !0)]),
							_: 1
						})),
						C(Y) ? (v(), p(l, { key: 2 }, [
							g(_, { "data-testid": "heckler-report-triage" }, {
								default: T(() => [
									m("h2", Ie, S(C(j)("heckler.report.triage")), 1),
									C(I).overdue ? (v(), p("p", Le, [g(s, {
										color: "warning",
										variant: "solid",
										icon: "i-lucide-clock-alert",
										label: C(j)("heckler.overdue"),
										"data-testid": "heckler-report-overdue"
									}, null, 8, ["label"])])) : f("", !0),
									g(u, {
										class: "mt-3",
										items: C(et),
										columns: 2
									}, null, 8, ["items"])
								]),
								_: 1
							}),
							g(_, { "data-testid": "heckler-report-issue" }, {
								default: T(() => [
									m("h2", Re, S(C(j)("heckler.report.issue")), 1),
									m("p", ze, [C(I).issue_url ? (v(), d(b, {
										key: 0,
										to: C(I).issue_url,
										external: "",
										target: "_blank",
										class: "inline-flex min-h-6 items-center underline underline-offset-2",
										"data-testid": "heckler-report-issue-link"
									}, {
										default: T(() => [h(S(C(I).issue_key ?? C(I).issue_url), 1)]),
										_: 1
									}, 8, ["to"])) : C(I).issue_key ? (v(), p("span", Be, S(C(I).issue_key), 1)) : (v(), p("span", Ve, S(C(j)("heckler.report.no_issue")), 1))]),
									C(I).related_key ? (v(), p("p", He, S(C(j)("heckler.report.related")) + ": " + S(C(I).related_key), 1)) : f("", !0)
								]),
								_: 1
							}),
							g(_, { "data-testid": "heckler-report-review" }, {
								default: T(() => [m("h2", Ue, S(C(j)("heckler.report.actions")), 1), m("div", We, [
									g(k, {
										open: C(U),
										"onUpdate:open": n[6] ||= (e) => Te(U) ? U.value = e : null,
										title: C(j)("heckler.report.approve_title", { reference: C(F) }),
										description: C(j)("heckler.report.approve_description")
									}, {
										body: T(() => [m("form", {
											id: "heckler-approve",
											class: "flex flex-col gap-4",
											"data-testid": "heckler-approve-form",
											onSubmit: E(rt, ["prevent"])
										}, [
											m("div", Ge, [
												g(w, {
													label: C(j)("heckler.report.override_type"),
													name: "type",
													error: C(G).type || void 0
												}, {
													default: T(() => [g(x, {
														modelValue: C(W).type,
														"onUpdate:modelValue": n[0] ||= (e) => C(W).type = e,
														items: C(Je),
														blank: C(j)("heckler.report.keep"),
														class: "w-44",
														"data-testid": "heckler-approve-type"
													}, null, 8, [
														"modelValue",
														"items",
														"blank"
													])]),
													_: 1
												}, 8, ["label", "error"]),
												g(w, {
													label: C(j)("heckler.report.override_priority"),
													name: "priority",
													error: C(G).priority || void 0
												}, {
													default: T(() => [g(x, {
														modelValue: C(W).priority,
														"onUpdate:modelValue": n[1] ||= (e) => C(W).priority = e,
														items: C(Ye),
														blank: C(j)("heckler.report.keep"),
														class: "w-44",
														"data-testid": "heckler-approve-priority"
													}, null, 8, [
														"modelValue",
														"items",
														"blank"
													])]),
													_: 1
												}, 8, ["label", "error"]),
												g(w, {
													label: C(j)("heckler.report.override_decision"),
													name: "decision",
													error: C(G).decision || void 0
												}, {
													default: T(() => [g(x, {
														modelValue: C(W).decision,
														"onUpdate:modelValue": n[2] ||= (e) => C(W).decision = e,
														items: C(Xe),
														blank: C(j)("heckler.report.keep"),
														class: "w-56",
														"data-testid": "heckler-approve-decision"
													}, null, 8, [
														"modelValue",
														"items",
														"blank"
													])]),
													_: 1
												}, 8, ["label", "error"])
											]),
											C(W).decision === "duplicate" ? (v(), d(w, {
												key: 0,
												label: C(j)("heckler.report.duplicate_of"),
												help: C(G).duplicate_of ? void 0 : C(j)("heckler.report.duplicate_of_help"),
												name: "duplicate_of",
												error: C(G).duplicate_of || void 0,
												required: ""
											}, {
												default: T(() => [g(D, {
													modelValue: C(W).duplicate_of,
													"onUpdate:modelValue": n[3] ||= (e) => C(W).duplicate_of = e,
													class: "w-full",
													"data-testid": "heckler-approve-duplicate-of"
												}, null, 8, ["modelValue"])]),
												_: 1
											}, 8, [
												"label",
												"help",
												"error"
											])) : f("", !0),
											g(w, {
												label: C(j)("heckler.report.override_summary"),
												name: "summary",
												error: C(G).summary || void 0
											}, {
												default: T(() => [g(D, {
													modelValue: C(W).summary,
													"onUpdate:modelValue": n[4] ||= (e) => C(W).summary = e,
													class: "w-full",
													"data-testid": "heckler-approve-summary"
												}, null, 8, ["modelValue"])]),
												_: 1
											}, 8, ["label", "error"]),
											g(w, {
												label: C(j)("heckler.report.public_note"),
												help: C(G).public_note ? void 0 : C(j)("heckler.report.public_note_help"),
												name: "public_note",
												error: C(G).public_note || void 0
											}, {
												default: T(() => [g(O, {
													modelValue: C(W).public_note,
													"onUpdate:modelValue": n[5] ||= (e) => C(W).public_note = e,
													rows: 3,
													class: "w-full",
													"data-testid": "heckler-approve-note"
												}, null, 8, ["modelValue"])]),
												_: 1
											}, 8, [
												"label",
												"help",
												"error"
											])
										], 32)]),
										footer: T(({ close: e }) => [g(r, {
											color: "neutral",
											variant: "ghost",
											"data-testid": "heckler-approve-cancel",
											onClick: e
										}, {
											default: T(() => [h(S(C(j)("heckler.cancel")), 1)]),
											_: 1
										}, 8, ["onClick"]), g(r, {
											type: "submit",
											form: "heckler-approve",
											loading: C(V),
											"data-testid": "heckler-approve-confirm"
										}, {
											default: T(() => [h(S(C(j)("heckler.report.approve")), 1)]),
											_: 1
										}, 8, ["loading"])]),
										default: T(() => [g(r, {
											icon: "i-lucide-check",
											disabled: !C(re).includes(C(I).status) || C(V),
											"data-testid": "heckler-report-approve"
										}, {
											default: T(() => [h(S(C(j)("heckler.report.approve")), 1)]),
											_: 1
										}, 8, ["disabled"])]),
										_: 1
									}, 8, [
										"open",
										"title",
										"description"
									]),
									g(r, {
										color: "neutral",
										variant: "outline",
										icon: "i-lucide-rotate-cw",
										disabled: !C(ee).includes(C(I).status) || C(V),
										"data-testid": "heckler-report-retry",
										onClick: it
									}, {
										default: T(() => [h(S(C(j)("heckler.report.retry")), 1)]),
										_: 1
									}, 8, ["disabled"]),
									g(k, {
										open: C(K),
										"onUpdate:open": n[9] ||= (e) => Te(K) ? K.value = e : null,
										title: C(j)("heckler.report.dismiss_title", { reference: C(F) }),
										description: C(j)("heckler.report.dismiss_description")
									}, {
										body: T(() => [m("form", {
											id: "heckler-dismiss",
											class: "flex flex-col gap-4",
											"data-testid": "heckler-dismiss-form",
											onSubmit: E(at, ["prevent"])
										}, [g(w, {
											label: C(j)("heckler.report.reason"),
											name: "reason",
											error: C(J).reason || void 0
										}, {
											default: T(() => [g(D, {
												modelValue: C(q).reason,
												"onUpdate:modelValue": n[7] ||= (e) => C(q).reason = e,
												class: "w-full",
												"data-testid": "heckler-dismiss-reason"
											}, null, 8, ["modelValue"])]),
											_: 1
										}, 8, ["label", "error"]), g(w, {
											label: C(j)("heckler.report.public_note"),
											help: C(J).public_note ? void 0 : C(j)("heckler.report.public_note_help"),
											name: "public_note",
											error: C(J).public_note || void 0
										}, {
											default: T(() => [g(O, {
												modelValue: C(q).public_note,
												"onUpdate:modelValue": n[8] ||= (e) => C(q).public_note = e,
												rows: 3,
												class: "w-full",
												"data-testid": "heckler-dismiss-note"
											}, null, 8, ["modelValue"])]),
											_: 1
										}, 8, [
											"label",
											"help",
											"error"
										])], 32)]),
										footer: T(({ close: e }) => [g(r, {
											color: "neutral",
											variant: "ghost",
											"data-testid": "heckler-dismiss-cancel",
											onClick: e
										}, {
											default: T(() => [h(S(C(j)("heckler.cancel")), 1)]),
											_: 1
										}, 8, ["onClick"]), g(r, {
											type: "submit",
											form: "heckler-dismiss",
											color: "error",
											loading: C(V),
											"data-testid": "heckler-dismiss-confirm"
										}, {
											default: T(() => [h(S(C(j)("heckler.report.dismiss")), 1)]),
											_: 1
										}, 8, ["loading"])]),
										default: T(() => [g(r, {
											color: "neutral",
											variant: "outline",
											icon: "i-lucide-x",
											disabled: !C(ne).includes(C(I).status) || C(V),
											"data-testid": "heckler-report-dismiss"
										}, {
											default: T(() => [h(S(C(j)("heckler.report.dismiss")), 1)]),
											_: 1
										}, 8, ["disabled"])]),
										_: 1
									}, 8, [
										"open",
										"title",
										"description"
									])
								])]),
								_: 1
							})
						], 64)) : f("", !0)
					], 64)) : f("", !0)])]),
					_: 1
				}, 8, ["record"])]),
				_: 1
			});
		};
	}
});
export { k as default };
