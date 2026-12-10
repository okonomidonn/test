"use client";

import { useEffect, useId, useRef, useState, type ReactNode } from "react";
import { HeroLeadForm } from "@/components/ai/hero-lead-form";

// 旅館・ホテル向けページ（/ai/hotel）で使う、動きのある部品。
// noveblo.com のUI見本（カード型アコーディオン・セグメント型タブ・左右分割のモーダル）を参考に、Tailwindで作り直した。

// よくある質問：カード型。1つ開くとほかは閉じる。高さは grid-rows で滑らかに開く（長い回答でも切れない）
export function FaqCards({ items }: { items: [string, string][] }) {
  const [open, setOpen] = useState<number | null>(0);
  const base = useId();
  return (
    <ul className="space-y-2">
      {items.map(([q, a], i) => {
        const isOpen = open === i;
        return (
          <li key={q} className={`rounded-lg transition-colors duration-200 ${isOpen ? "bg-white shadow-[0_8px_24px_rgba(15,37,89,0.08)] ring-1 ring-slate-200" : "bg-[#F1F4F9] hover:bg-[#E8EDF5]"}`}>
            <h3>
              <button
                type="button"
                id={`${base}-q${i}`}
                aria-expanded={isOpen}
                aria-controls={`${base}-a${i}`}
                onClick={() => setOpen(isOpen ? null : i)}
                className="flex w-full items-start justify-between gap-4 px-5 py-4 text-left text-base font-bold text-slate-900 sm:px-6 sm:py-5 sm:text-lg"
              >
                <span className="flex gap-3"><span aria-hidden className="font-num text-brand">Q</span>{q}</span>
                <span aria-hidden className={`mt-0.5 grid h-6 w-6 shrink-0 place-items-center rounded-full text-sm transition duration-300 ${isOpen ? "rotate-45 bg-brand text-white" : "bg-white text-slate-500"}`}>＋</span>
              </button>
            </h3>
            <div
              id={`${base}-a${i}`}
              role="region"
              aria-labelledby={`${base}-q${i}`}
              inert={!isOpen}
              className={`grid transition-[grid-template-rows] duration-300 ease-[cubic-bezier(0.4,0,0.2,1)] ${isOpen ? "grid-rows-[1fr]" : "grid-rows-[0fr]"}`}
            >
              <div className="overflow-hidden">
                <p className={`px-5 pb-5 pl-11 leading-relaxed text-slate-700 transition duration-300 sm:px-6 sm:pl-12 ${isOpen ? "translate-y-0 opacity-100" : "-translate-y-2 opacity-0"}`}>{a}</p>
              </div>
            </div>
          </li>
        );
      })}
    </ul>
  );
}

// セグメント型のタブ：灰色の台の上で、選んだものだけ白く浮かせる。矢印キーでも切り替えられる
export function SegmentTabs({ tabs }: { tabs: { label: string; panel: ReactNode }[] }) {
  const [active, setActive] = useState(0);
  const base = useId();
  const refs = useRef<(HTMLButtonElement | null)[]>([]);
  const move = (to: number) => {
    const n = (to + tabs.length) % tabs.length;
    setActive(n);
    refs.current[n]?.focus();
  };
  return (
    <div>
      <div role="tablist" aria-label="整えること" className="grid grid-cols-2 gap-1 rounded-lg bg-[#E6EBF3] p-1 sm:flex">
        {tabs.map((t, i) => (
          <button
            key={t.label}
            ref={(el) => { refs.current[i] = el; }}
            type="button"
            role="tab"
            id={`${base}-t${i}`}
            aria-selected={active === i}
            aria-controls={`${base}-p${i}`}
            tabIndex={active === i ? 0 : -1}
            onClick={() => setActive(i)}
            onKeyDown={(e) => {
              if (e.key === "ArrowRight") move(i + 1);
              if (e.key === "ArrowLeft") move(i - 1);
            }}
            className={`palt min-h-11 flex-1 rounded-md px-3 py-2.5 text-sm font-bold transition duration-200 sm:text-base ${active === i ? "bg-white text-brand shadow-[0_1px_3px_rgba(0,0,0,0.12)]" : "text-slate-600 hover:bg-black/5 hover:text-slate-900"}`}
          >
            {t.label}
          </button>
        ))}
      </div>
      {tabs.map((t, i) => (
        <div
          key={t.label}
          role="tabpanel"
          id={`${base}-p${i}`}
          aria-labelledby={`${base}-t${i}`}
          hidden={active !== i}
          className="mt-3 animate-[hotel-fade_0.3s_ease]"
        >
          {t.panel}
        </div>
      ))}
    </div>
  );
}

// 申し込み：左右2分割のモーダル（<dialog> を使い、Escで閉じる・背景はスクロールしない）
const DIALOG_ID = "hotel-apply-dialog";

export function ApplyTrigger({ children, className }: { children: ReactNode; className: string }) {
  return (
    <a
      href="/ai/hotel#apply"
      className={className}
      onClick={(e) => {
        const d = document.getElementById(DIALOG_ID) as HTMLDialogElement | null;
        if (!d?.showModal) return; // 開けないときは、ページ下の申し込みへ移動する
        e.preventDefault();
        d.showModal();
      }}
    >
      {children}
    </a>
  );
}

export function ApplyDialog() {
  const ref = useRef<HTMLDialogElement>(null);
  useEffect(() => {
    const d = ref.current;
    if (!d) return;
    const lock = () => { document.documentElement.style.overflow = d.open ? "hidden" : ""; };
    const obs = new MutationObserver(lock);
    obs.observe(d, { attributes: true, attributeFilter: ["open"] });
    return () => { obs.disconnect(); document.documentElement.style.overflow = ""; };
  }, []);
  return (
    <dialog
      ref={ref}
      id={DIALOG_ID}
      aria-labelledby="hotel-apply-title"
      onClick={(e) => { if (e.target === e.currentTarget) e.currentTarget.close(); }}
      className="m-auto max-h-[calc(100dvh-2rem)] w-[min(64rem,calc(100vw-2rem))] overflow-hidden rounded-xl p-0 text-slate-900 shadow-[0_32px_80px_rgba(0,0,0,0.35)] backdrop:bg-[#0B1530]/60 backdrop:backdrop-blur-[2px] open:animate-[hotel-rise_0.5s_cubic-bezier(0.16,1,0.3,1)]"
    >
      <div className="grid max-h-[calc(100dvh-2rem)] overflow-y-auto md:grid-cols-[0.85fr_1fr]">
        <div className="bg-[#0F2559] px-7 py-8 text-white sm:px-10 sm:py-12">
          <p className="text-sm font-bold text-blue-200">旅館・ホテルの無料診断</p>
          <p id="hotel-apply-title" className="palt mt-3 text-2xl font-bold leading-snug sm:text-3xl">3営業日以内に、<br />診断結果をお送りします。</p>
          <ul className="mt-6 hidden space-y-3 text-sm text-blue-50 md:block">
            {["御社の宿が、AIの答えに出てくるか", "料金・設備などが正しく伝わっているか", "最初に直す3つ"].map((t) => (
              <li key={t} className="flex gap-2"><span aria-hidden className="text-blue-300">✓</span>{t}</li>
            ))}
          </ul>
          <p className="mt-6 text-xs text-blue-200 md:mt-10">費用はかかりません。宿の公式サイトのURLだけで始められます。</p>
        </div>
        <div className="relative px-7 py-8 sm:px-10 sm:py-12">
          <form method="dialog" className="absolute right-4 top-4">
            <button aria-label="閉じる" className="grid h-11 w-11 place-items-center rounded-full border-2 border-slate-200 text-lg text-slate-500 transition duration-300 hover:rotate-90 hover:border-slate-300 hover:text-slate-900">×</button>
          </form>
          <HeroLeadForm idPrefix="dlg" plan="hotel" companyLabel="宿の名前（会社名）" companyPlaceholder="例）ススメル旅館" urlLabel="宿の公式サイトのURL" urlPlaceholder="例）https://example-ryokan.jp" />
        </div>
      </div>
    </dialog>
  );
}
