"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { btn } from "@/components/ai/ds";

// ログインしていない人向けのメニュー。トップ（/ai）と運営者ページは会社全体の項目、
// 旅館・ホテル向けページ（/ai/hotel）はホテル向け、それ以外は求人サイト向けの項目と申し込み先にする
const CORP = {
  items: [["/ai/jobs", "求人サイト向け"], ["/ai/hotel", "旅館・ホテル向け"], ["/ai#how", "進め方"], ["/ai#case", "実績"], ["/ai/about", "運営者"]],
  apply: "/ai#apply",
  consult: null,
};
const JOBS = {
  items: [["/ai/jobs#why", "求職者のAI利用"], ["/ai/jobs#case", "実例"], ["/ai/jobs#features", "診断の内容"], ["/ai/pricing", "料金"], ["/ai/jobs#faq", "よくある質問"]],
  apply: "/ai/jobs#apply",
  consult: "/ai/apply?plan=production",
};
const HOTEL = {
  items: [["/ai/hotel#why", "AIでの宿選び"], ["/ai/hotel#check", "診断の内容"], ["/ai/hotel#fix", "整えること"], ["/ai/hotel#pricing", "料金"], ["/ai/hotel#faq", "よくある質問"]],
  apply: "/ai/hotel#apply",
  consult: null,
};

export function PublicNav() {
  const pathname = usePathname();
  const site =
    pathname === "/ai" || pathname === "/ai/about" ? CORP
    : pathname === "/ai/hotel" || pathname.startsWith("/ai/hotel/") ? HOTEL
    : JOBS;
  const nav = "rounded-md px-1.5 py-1.5 text-sm font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900 sm:px-2.5";

  return (
    <>
      <nav className="hidden items-center gap-1 lg:flex" aria-label="メインメニュー">
        {site.items.map(([href, label]) => (
          <Link key={href} href={href} className={nav}>
            {label}
          </Link>
        ))}
      </nav>
      <div className="ml-auto flex items-center gap-1 whitespace-nowrap sm:gap-2">
        {site.consult && (
          <Link href={site.consult} className="hidden min-h-9 items-center rounded-md border border-slate-300 px-4 text-sm font-bold text-slate-800 transition hover:bg-slate-50 lg:inline-flex">
            ご相談
          </Link>
        )}
        <Link
          href={site.apply}
          className={`${btn("primary")} min-h-11 max-[359px]:px-2 lg:min-h-9`}
          aria-label="無料で診断"
          onClick={(e) => {
            // ホテル向けページでは、申し込みのモーダルがあればそれを開く
            const d = site === HOTEL ? (document.getElementById("hotel-apply-dialog") as HTMLDialogElement | null) : null;
            if (!d?.showModal) return;
            e.preventDefault();
            d.showModal();
          }}
        >
          無料で診断
        </Link>
        <details className="relative lg:hidden">
          <summary aria-label="メニュー" className="flex min-h-11 min-w-11 cursor-pointer list-none items-center justify-center rounded-lg px-2 text-sm font-semibold text-slate-700 focus-visible:outline-2 focus-visible:outline-brand"><span className="hidden min-[400px]:inline">メニュー</span><span aria-hidden className="text-lg min-[400px]:ml-1">☰</span></summary>
          <nav aria-label="メインメニュー" className="absolute right-0 top-full z-50 mt-2 w-64 rounded-xl border border-slate-200 bg-white p-2 shadow-lg">
            {site.items.map(([href, label]) => <a key={href} href={href} className="block rounded-lg px-4 py-3 text-base font-medium text-slate-800 hover:bg-blue-50">{label}</a>)}
          </nav>
        </details>
      </div>
    </>
  );
}
