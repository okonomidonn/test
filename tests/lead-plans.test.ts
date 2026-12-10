import test from "node:test";
import assert from "node:assert/strict";
import { HOTEL_HEADING, LEAD_PLANS, leadLabel, leadMessage, resolveLeadPlan } from "../src/lib/leads/plans";

test("月額の希望プランは本文が空でも保存・一覧表示まで失われない", () => {
  for (const plan of ["basic", "production"] as const) {
    const selected = resolveLeadPlan(plan);
    const stored = leadMessage(selected);
    assert.equal(leadLabel(LEAD_PLANS[selected].kind, stored), LEAD_PLANS[plan].label);
    assert.equal(leadLabel("TRIAL", leadMessage(selected, "予算と対象範囲を相談したい")), LEAD_PLANS[plan].label);
    assert.ok(leadMessage(selected, "相談本文")?.endsWith("\n相談本文"));
  }
});

test("以前のフォーム・既存データと不正なクエリ値は月額に誤分類しない", () => {
  for (const invalid of [undefined, null, "toString", "__proto__", ["basic"], "unknown"]) {
    assert.equal(resolveLeadPlan(invalid), "check");
    assert.equal(resolveLeadPlan(invalid, "TRIAL"), "trial");
  }
  assert.equal(leadMessage("trial", "相談"), "相談");
  assert.equal(leadMessage("check"), undefined);
  assert.equal(leadLabel("TRIAL", "以前の相談"), "トライアル");
  assert.equal(leadLabel("CHECK", "【制作プランのご相談】"), "無料チェック");
});

test("資料請求は無料チェックの種別で保存し、見出しで見分ける", () => {
  const stored = leadMessage("book");
  assert.equal(LEAD_PLANS.book.kind, "CHECK");
  assert.equal(leadLabel("CHECK", stored), "資料請求");
  assert.equal(leadLabel("CHECK", "ふつうの相談"), "無料チェック");
});

test("旅館・ホテルの無料診断は無料チェックの種別で保存し、見出しで見分ける", () => {
  const plan = resolveLeadPlan("hotel");
  assert.equal(LEAD_PLANS[plan].kind, "CHECK");
  assert.equal(leadMessage(plan), HOTEL_HEADING);
  assert.equal(leadLabel("CHECK", leadMessage(plan, "露天風呂付き客室があります")), "旅館・ホテルの無料診断");
  // 有料相談の本文がたまたま同じ見出しで始まっても、ホテルの無料診断にはしない
  assert.equal(leadLabel("TRIAL", HOTEL_HEADING), "トライアル");
});
