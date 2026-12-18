import { a as e, d as t, f as n, l as r, m as i, n as a, p as o, r as s, s as c, t as l, u as ee } from "./api-Cu6P92M9.js";
import { AtriumIntegrationScreen as te, AtriumNoAccess as ne, AtriumPageHeader as re, AtriumSelect as ie, integrationData as u, useAtriumIntegration as d, useAtriumScreen as f, useHead as p } from "@refactor-circus/atrium";
import { UAlert as ae, UBadge as oe, UButton as se, UCard as ce, UCheckbox as le, UDashboardNavbar as ue, UDashboardPanel as de, UEmpty as fe, UFormField as pe, UInput as me, ULink as he, UModal as ge, USkeleton as _e, UTable as ve, UTextarea as ye } from "@refactor-circus/atrium/ui";
import { Fragment as m, computed as h, createBlock as g, createCommentVNode as _, createElementBlock as v, createElementVNode as y, createTextVNode as b, createVNode as x, defineComponent as be, isRef as S, onMounted as C, openBlock as w, reactive as T, ref as E, renderList as xe, shallowRef as D, toDisplayString as O, unref as k, watch as Se, withCtx as A, withModifiers as j } from "vue";
import { useI18n as M } from "vue-i18n";
// src/pages/reports/index.vue?vue&type=script&setup=true&lang.ts
var Ce = {
	class: "space-y-4",
	"data-testid": "heckler-reports-page"
}, we = ["aria-label"], Te = { class: "mt-field-label flex h-field items-center" }, Ee = {
	class: "flex flex-wrap items-center gap-3",
	"data-testid": "heckler-bulk"
}, De = {
	class: "text-sm text-muted",
	"data-testid": "heckler-selected"
}, Oe = { class: "flex flex-wrap items-center gap-1" }, ke = { class: "line-clamp-2 max-w-md" }, Ae = { class: "flex flex-wrap items-center gap-1 tabular-nums" }, je = {
	key: 1,
	class: "space-y-2",
	"data-testid": "heckler-mine"
}, Me = { class: "flex min-w-0 flex-wrap items-center justify-between gap-3" }, Ne = { class: "min-w-0" }, Pe = { class: "flex flex-wrap items-center gap-2" }, Fe = { class: "font-mono text-sm" }, Ie = { class: "mt-1 line-clamp-2 text-sm" }, Le = { class: "text-sm text-muted" }, N = /* @__PURE__ */ be({
	__name: "index",
	setup(be, { expose: N }) {
		let { t: P, locale: F } = M(), { client: I } = d("heckler"), { data: Re } = f("heckler.reports"), L = h(() => r(Re.value?.data?.options)), R = E(null), z = D([]), B = D(null), V = D(null), H = E(!0), U = E(""), W = T({
			status: "",
			type: "",
			priority: "",
			overdue: !1
		}), G = E([]), K = E(!1), q = E(null), J = E(!1), Y = E(""), X = E(""), Z = E({}), ze = h(() => R.value === "mine" ? P("heckler.mine.title") : P("heckler.inbox.title")), Be = h(() => e.map((e) => ({
			value: e,
			label: P(`heckler.status.${e}`)
		}))), Ve = h(() => Object.entries(L.value.types).map(([e, t]) => ({
			value: e,
			label: t
		}))), He = h(() => s.map((e) => ({
			value: e,
			label: P(`heckler.priority.${e}`)
		}))), Ue = h(() => [
			{
				id: "select",
				header: P("heckler.inbox.select_all")
			},
			{
				accessorKey: "reference",
				header: P("heckler.inbox.reference")
			},
			{
				accessorKey: "type",
				header: P("heckler.inbox.type")
			},
			{
				accessorKey: "status",
				header: P("heckler.inbox.status")
			},
			{
				accessorKey: "priority",
				header: P("heckler.inbox.priority")
			},
			{
				accessorKey: "summary",
				header: P("heckler.inbox.summary")
			},
			{
				accessorKey: "age_hours",
				header: P("heckler.inbox.age")
			}
		]), Q = h({
			get: () => G.value.length === 0 ? !1 : G.value.length === z.value.length || "indeterminate",
			set: (e) => {
				G.value = e === !0 ? z.value.map((e) => e.reference) : [];
			}
		});
		function We(e) {
			return R.value === "mine" ? e === null ? {} : { cursor: e } : {
				all: 1,
				...W.status === "" ? {} : { status: W.status },
				...W.type === "" ? {} : { type: W.type },
				...W.priority === "" ? {} : { priority: W.priority },
				...W.overdue ? { overdue: 1 } : {},
				...e === null ? {} : { cursor: e }
			};
		}
		async function Ge(e) {
			return u(await I.GET("/reports", { params: { query: We(e) } }));
		}
		async function $(e = null) {
			if (I) {
				H.value = !0, V.value = null;
				try {
					if (R.value === null) {
						R.value = "inbox";
						try {
							let t = await Ge(e);
							z.value = t.data, B.value = t.meta?.next_cursor ?? null;
							return;
						} catch (e) {
							if (o(e) !== 403) throw e;
							R.value = "mine";
						}
					}
					let t = await Ge(e);
					z.value = e === null ? t.data : [...z.value, ...t.data], B.value = t.meta?.next_cursor ?? null, e === null && (G.value = []);
				} catch (e) {
					V.value = e;
				} finally {
					H.value = !1;
				}
			}
		}
		async function Ke(e, t = {}) {
			if (!I) return !1;
			K.value = !0, q.value = null;
			let n = [], r = 0, i = null;
			for (let a of [...G.value]) try {
				let n = { path: { report: a } };
				u(e === "approve" ? await I.POST("/reports/{report}/approve", {
					params: n,
					body: t
				}) : await I.POST("/reports/{report}/dismiss", {
					params: n,
					body: t
				})), r++;
			} catch (t) {
				if (e === "dismiss" && o(t) === 422 && (c(t, "reason") ?? c(t, "public_note")) !== null) {
					i = t;
					break;
				}
				let r = o(t) === 403 ? P("heckler.report.forbidden") : c(t) ?? ee(t) ?? String(o(t) ?? "");
				n.push(`${a} (${r})`);
			}
			if (K.value = !1, i !== null) return Z.value = {
				reason: c(i, "reason") ?? "",
				public_note: c(i, "public_note") ?? ""
			}, !1;
			let a = P(e === "approve" ? "heckler.inbox.approved" : "heckler.inbox.dismissed", { count: r }, r), s = n.length === 0 ? a : P("heckler.inbox.partly", {
				done: a,
				failed: n.join(", ")
			});
			return q.value = {
				color: n.length === 0 ? "success" : "error",
				text: s
			}, U.value = s, await $(), !0;
		}
		async function qe() {
			await Ke("approve");
		}
		async function Je() {
			Z.value = {}, await Ke("dismiss", {
				...Y.value.trim() === "" ? {} : { reason: Y.value.trim() },
				...X.value.trim() === "" ? {} : { public_note: X.value.trim() }
			}) && (J.value = !1, Y.value = "", X.value = "");
		}
		function Ye(e, t) {
			G.value = t === !0 ? [.../* @__PURE__ */ new Set([...G.value, e])] : G.value.filter((t) => t !== e);
		}
		function Xe(e) {
			return e === void 0 ? "" : e < 48 ? P("heckler.age.hours", { count: e }) : P("heckler.age.days", { count: Math.floor(e / 24) });
		}
		let Ze = (e) => L.value.types[e] ?? e, Qe = (e) => e === null ? "" : new Date(e).toLocaleString(F.value), $e = h(() => z.value.some((e) => G.value.includes(e.reference) && l.includes(e.status))), et = h(() => z.value.some((e) => G.value.includes(e.reference) && a.includes(e.status)));
		return Se(() => ({ ...W }), () => {
			R.value === "inbox" && $();
		}), p({ title: () => P("heckler.title") }), C(() => void $()), N({ load: $ }), (e, r) => {
			let a = ue, s = re, c = ne, l = ae, ee = _e, u = ie, d = pe, f = le, p = se, h = me, be = ye, C = ge, T = fe, E = he, D = oe, Se = ve, M = ce, N = te, F = de;
			return w(), g(F, null, {
				header: A(() => [x(a, { title: k(P)("heckler.title") }, null, 8, ["title"])]),
				body: A(() => [x(N, { "screen-key": "heckler.reports" }, {
					default: A(() => [y("div", Ce, [
						x(s, {
							title: k(ze),
							description: k(R) === "mine" ? k(P)("heckler.mine.description") : k(P)("heckler.inbox.description"),
							"data-testid": k(R) === "mine" ? "heckler-mine-header" : "heckler-inbox-header"
						}, null, 8, [
							"title",
							"description",
							"data-testid"
						]),
						x(i, { message: k(U) }, null, 8, ["message"]),
						k(o)(k(V)) === 403 ? (w(), g(c, { key: 0 })) : k(V) ? (w(), g(l, {
							key: 1,
							color: "error",
							icon: "i-lucide-circle-alert",
							title: k(P)("heckler.inbox.load_failed"),
							"data-testid": "heckler-reports-failed"
						}, null, 8, ["title"])) : k(R) === null || k(H) && k(z).length === 0 && k(R) === "mine" ? (w(), g(ee, {
							key: 2,
							class: "h-24"
						})) : k(R) === "inbox" ? (w(), v(m, { key: 3 }, [
							y("form", {
								class: "flex flex-wrap items-start gap-3",
								"aria-label": k(P)("heckler.inbox.filters"),
								"data-testid": "heckler-inbox-filters",
								onSubmit: r[4] ||= j(() => {}, ["prevent"])
							}, [
								x(d, {
									label: k(P)("heckler.inbox.status"),
									name: "status"
								}, {
									default: A(() => [x(u, {
										modelValue: k(W).status,
										"onUpdate:modelValue": r[0] ||= (e) => k(W).status = e,
										items: k(Be),
										blank: k(P)("heckler.inbox.any"),
										class: "w-48",
										"data-testid": "heckler-filter-status"
									}, null, 8, [
										"modelValue",
										"items",
										"blank"
									])]),
									_: 1
								}, 8, ["label"]),
								x(d, {
									label: k(P)("heckler.inbox.type"),
									name: "type"
								}, {
									default: A(() => [x(u, {
										modelValue: k(W).type,
										"onUpdate:modelValue": r[1] ||= (e) => k(W).type = e,
										items: k(Ve),
										blank: k(P)("heckler.inbox.any"),
										class: "w-40",
										"data-testid": "heckler-filter-type"
									}, null, 8, [
										"modelValue",
										"items",
										"blank"
									])]),
									_: 1
								}, 8, ["label"]),
								x(d, {
									label: k(P)("heckler.inbox.priority"),
									name: "priority"
								}, {
									default: A(() => [x(u, {
										modelValue: k(W).priority,
										"onUpdate:modelValue": r[2] ||= (e) => k(W).priority = e,
										items: k(He),
										blank: k(P)("heckler.inbox.any"),
										class: "w-40",
										"data-testid": "heckler-filter-priority"
									}, null, 8, [
										"modelValue",
										"items",
										"blank"
									])]),
									_: 1
								}, 8, ["label"]),
								y("div", Te, [x(f, {
									modelValue: k(W).overdue,
									"onUpdate:modelValue": r[3] ||= (e) => k(W).overdue = e,
									label: k(P)("heckler.inbox.overdue_only"),
									ui: {
										container: "h-6",
										base: "size-6"
									},
									"data-testid": "heckler-filter-overdue"
								}, null, 8, ["modelValue", "label"])])
							], 40, we),
							y("div", Ee, [
								y("span", De, O(k(P)("heckler.inbox.selected", { count: k(G).length })), 1),
								x(p, {
									icon: "i-lucide-check",
									disabled: !k($e) || k(K),
									loading: k(K),
									"data-testid": "heckler-approve-selected",
									onClick: qe
								}, {
									default: A(() => [b(O(k(P)("heckler.inbox.approve_selected")), 1)]),
									_: 1
								}, 8, ["disabled", "loading"]),
								x(C, {
									open: k(J),
									"onUpdate:open": r[7] ||= (e) => S(J) ? J.value = e : null,
									title: k(P)("heckler.inbox.dismiss_selected"),
									description: k(P)("heckler.report.dismiss_description")
								}, {
									body: A(() => [y("form", {
										id: "heckler-bulk-dismiss",
										class: "flex flex-col gap-4",
										"data-testid": "heckler-bulk-dismiss-form",
										onSubmit: j(Je, ["prevent"])
									}, [x(d, {
										label: k(P)("heckler.report.reason"),
										name: "reason",
										error: k(Z).reason || void 0
									}, {
										default: A(() => [x(h, {
											modelValue: k(Y),
											"onUpdate:modelValue": r[5] ||= (e) => S(Y) ? Y.value = e : null,
											class: "w-full",
											"data-testid": "heckler-bulk-dismiss-reason"
										}, null, 8, ["modelValue"])]),
										_: 1
									}, 8, ["label", "error"]), x(d, {
										label: k(P)("heckler.report.public_note"),
										help: k(Z).public_note ? void 0 : k(P)("heckler.report.public_note_help"),
										name: "public_note",
										error: k(Z).public_note || void 0
									}, {
										default: A(() => [x(be, {
											modelValue: k(X),
											"onUpdate:modelValue": r[6] ||= (e) => S(X) ? X.value = e : null,
											rows: 3,
											class: "w-full",
											"data-testid": "heckler-bulk-dismiss-note"
										}, null, 8, ["modelValue"])]),
										_: 1
									}, 8, [
										"label",
										"help",
										"error"
									])], 32)]),
									footer: A(({ close: e }) => [x(p, {
										color: "neutral",
										variant: "ghost",
										"data-testid": "heckler-bulk-dismiss-cancel",
										onClick: e
									}, {
										default: A(() => [b(O(k(P)("heckler.cancel")), 1)]),
										_: 1
									}, 8, ["onClick"]), x(p, {
										type: "submit",
										form: "heckler-bulk-dismiss",
										color: "error",
										loading: k(K),
										"data-testid": "heckler-bulk-dismiss-confirm"
									}, {
										default: A(() => [b(O(k(P)("heckler.inbox.dismiss_selected")), 1)]),
										_: 1
									}, 8, ["loading"])]),
									default: A(() => [x(p, {
										color: "neutral",
										variant: "outline",
										icon: "i-lucide-x",
										disabled: !k(et) || k(K),
										"data-testid": "heckler-dismiss-selected"
									}, {
										default: A(() => [b(O(k(P)("heckler.inbox.dismiss_selected")), 1)]),
										_: 1
									}, 8, ["disabled"])]),
									_: 1
								}, 8, [
									"open",
									"title",
									"description"
								])
							]),
							k(q) ? (w(), g(l, {
								key: 0,
								color: k(q).color,
								variant: "subtle",
								title: k(q).text,
								"data-testid": "heckler-bulk-outcome"
							}, null, 8, ["color", "title"])) : _("", !0),
							!k(H) && k(z).length === 0 ? (w(), g(T, {
								key: 1,
								icon: "i-lucide-inbox",
								title: k(P)("heckler.inbox.empty"),
								description: k(P)("heckler.inbox.empty_description"),
								"data-testid": "heckler-inbox-empty"
							}, null, 8, ["title", "description"])) : (w(), g(Se, {
								key: 2,
								data: k(z),
								columns: k(Ue),
								loading: k(H),
								"data-testid": "heckler-inbox"
							}, {
								"select-header": A(() => [x(f, {
									modelValue: k(Q),
									"onUpdate:modelValue": r[8] ||= (e) => S(Q) ? Q.value = e : null,
									"aria-label": k(P)("heckler.inbox.select_all"),
									ui: {
										container: "h-6",
										base: "size-6"
									},
									"data-testid": "heckler-select-all"
								}, null, 8, ["modelValue", "aria-label"])]),
								"select-cell": A(({ row: e }) => [x(f, {
									"model-value": k(G).includes(e.original.reference),
									"aria-label": k(P)("heckler.inbox.select", { reference: e.original.reference }),
									ui: {
										container: "h-6",
										base: "size-6"
									},
									"data-testid": `heckler-select-${e.original.reference}`,
									"onUpdate:modelValue": (t) => Ye(e.original.reference, t)
								}, null, 8, [
									"model-value",
									"aria-label",
									"data-testid",
									"onUpdate:modelValue"
								])]),
								"reference-cell": A(({ row: e }) => [x(E, {
									to: k(t)(e.original.reference),
									class: "inline-flex min-h-6 items-center font-mono underline underline-offset-2",
									"data-testid": `heckler-report-row-${e.original.reference}`
								}, {
									default: A(() => [b(O(e.original.reference), 1)]),
									_: 2
								}, 1032, ["to", "data-testid"])]),
								"type-cell": A(({ row: e }) => [b(O(Ze(e.original.type)), 1)]),
								"status-cell": A(({ row: e }) => [y("span", Oe, [x(D, {
									color: k(n)(e.original.status),
									variant: "subtle",
									label: k(P)(`heckler.status.${e.original.status}`)
								}, null, 8, ["color", "label"]), e.original.flag ? (w(), g(D, {
									key: 0,
									color: "error",
									variant: "outline",
									label: e.original.flag
								}, null, 8, ["label"])) : _("", !0)])]),
								"priority-cell": A(({ row: e }) => [b(O(e.original.priority ? k(P)(`heckler.priority.${e.original.priority}`) : k(P)("heckler.none")), 1)]),
								"summary-cell": A(({ row: e }) => [y("span", ke, O(e.original.summary ?? e.original.message), 1)]),
								"age_hours-cell": A(({ row: e }) => [y("span", Ae, [b(O(Xe(e.original.age_hours)) + " ", 1), e.original.overdue ? (w(), g(D, {
									key: 0,
									color: "warning",
									variant: "solid",
									icon: "i-lucide-clock-alert",
									label: k(P)("heckler.overdue"),
									"data-testid": `heckler-overdue-${e.original.reference}`
								}, null, 8, ["label", "data-testid"])) : _("", !0)])]),
								_: 1
							}, 8, [
								"data",
								"columns",
								"loading"
							])),
							k(B) ? (w(), g(p, {
								key: 3,
								color: "neutral",
								variant: "ghost",
								loading: k(H),
								"data-testid": "heckler-reports-more",
								onClick: r[9] ||= (e) => $(k(B))
							}, {
								default: A(() => [b(O(k(P)("heckler.more")), 1)]),
								_: 1
							}, 8, ["loading"])) : _("", !0)
						], 64)) : (w(), v(m, { key: 4 }, [k(z).length === 0 ? (w(), g(T, {
							key: 0,
							icon: "i-lucide-message-square",
							title: k(P)("heckler.mine.empty"),
							description: k(P)("heckler.mine.empty_description"),
							"data-testid": "heckler-mine-empty"
						}, null, 8, ["title", "description"])) : (w(), v("ul", je, [(w(!0), v(m, null, xe(k(z), (e) => (w(), v("li", { key: e.reference }, [x(M, { "data-testid": `heckler-mine-${e.reference}` }, {
							default: A(() => [y("div", Me, [y("div", Ne, [
								y("p", Pe, [
									y("span", Fe, O(e.reference), 1),
									x(D, {
										color: "neutral",
										variant: "outline",
										label: Ze(e.type)
									}, null, 8, ["label"]),
									x(D, {
										color: k(n)(e.public_status),
										variant: "subtle",
										label: k(P)(`heckler.public_status.${e.public_status}`),
										"data-testid": `heckler-mine-status-${e.reference}`
									}, null, 8, [
										"color",
										"label",
										"data-testid"
									])
								]),
								y("p", Ie, O(e.message), 1),
								y("p", Le, O(k(P)("heckler.mine.sent", { when: Qe(e.submitted_at) })), 1)
							]), x(p, {
								to: k(t)(e.reference),
								color: "neutral",
								variant: "subtle",
								"trailing-icon": "i-lucide-arrow-right",
								"aria-label": `${k(P)("heckler.open")} ${e.reference}`,
								"data-testid": "heckler-mine-open"
							}, {
								default: A(() => [b(O(k(P)("heckler.open")), 1)]),
								_: 1
							}, 8, ["to", "aria-label"])])]),
							_: 2
						}, 1032, ["data-testid"])]))), 128))])), k(B) ? (w(), g(p, {
							key: 2,
							color: "neutral",
							variant: "ghost",
							loading: k(H),
							"data-testid": "heckler-reports-more",
							onClick: r[10] ||= (e) => $(k(B))
						}, {
							default: A(() => [b(O(k(P)("heckler.more")), 1)]),
							_: 1
						}, 8, ["loading"])) : _("", !0)], 64))
					])]),
					_: 1
				})]),
				_: 1
			});
		};
	}
});
export { N as default };
