import type { Metadata } from "next";
import Link from "next/link";
import { Noto_Sans_JP } from "next/font/google";
import { auth, signOut } from "@/auth";
import { btn } from "@/components/ai/ds";
import { Logo } from "@/components/ai/logo";
import { PublicNav } from "@/components/ai/public-nav";
import { CONTACT } from "@/lib/contact";

// 文章・見出し・数字はすべて Noto Sans JP（日本語は文字数が多いため先読みせず、使う文字だけ読み込む）
const jp = Noto_Sans_JP({ variable: "--font-ai-jp", weight: ["400", "500", "700", "900"], preload: false, display: "swap" });

export const metadata: Metadata = {
  metadataBase: new URL("https://www.aisusumeru.com"),
  title: "AIススメル | ChatGPT・Geminiで選ばれるためのAI検索対策",
  description: "求人サイト・人材サービスと旅館・ホテル専門のAI検索対策。ChatGPT・Geminiでの紹介状況を調べ、選ばれる理由づくりまでご支援します。",
  openGraph: {
    siteName: "AIススメル",
    locale: "ja_JP",
    type: "website",
    images: [{ url: "/ai/img/og.png", width: 1200, height: 630, alt: "求人は、AIで探す時代へ。AIススメル" }],
  },
  twitter: { card: "summary_large_image", images: ["/ai/img/og.png"] },
  // Google Search Console と Bing Webmaster Tools の所有権確認用（確認後も消さない）
  verification: {
    google: "AnL_I3iDM2wigyvmdpcU53FdIvhV1TuMuu56e3CG4kM",
    other: { "msvalidate.01": "1A3B910C196EC3359CEC5C3CF391AB46" },
  },
};

export default async function AiLayout({ children }: LayoutProps<"/ai">) {
  const session = await auth();
  const user = session?.user;

  const nav = "rounded-md px-1.5 py-1.5 text-sm font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900 sm:px-2.5";

  return (
    <div className={`${jp.variable} ai-scope flex flex-1 flex-col overflow-x-clip`}>
      <header className="sticky top-0 z-40 border-b border-slate-200 bg-white/95 backdrop-blur print:hidden">
        <div className="mx-auto flex min-h-14 max-w-6xl flex-wrap items-center gap-2 px-3 py-1.5 sm:h-14 sm:flex-nowrap sm:gap-6 sm:px-6 sm:py-0">
          <Link href={user ? "/ai/app" : "/ai"} aria-label="AIススメル" className="flex min-h-11 shrink-0 items-center">
            <Logo />
          </Link>
          {user ? (
            <nav className="ml-auto flex items-center gap-0.5 whitespace-nowrap sm:gap-1">
              <Link href="/ai/app" className={nav}>
                サービス一覧
              </Link>
              {user.role === "OWNER" && (
                <Link href="/ai/app/billing" className={nav}>
                  料金
                </Link>
              )}
              {user.role === "TEAM" && (
                <Link href="/ai/app/leads" className={nav}>
                  申し込み
                </Link>
              )}
              {user.role === "TEAM" && (
                <Link href="/dashboard" className={`${nav} hidden sm:inline-flex`}>
                  SocialDesk
                </Link>
              )}
              <form
                action={async () => {
                  "use server";
                  await signOut({ redirectTo: "/ai" });
                }}
              >
                <button type="submit" className={btn("secondary")}>
                  ログアウト
                </button>
              </form>
            </nav>
          ) : (
            <PublicNav />
          )}
        </div>
      </header>
      <main className="mx-auto w-full max-w-6xl flex-1 px-4 py-8 sm:px-6 print:max-w-none print:p-0">{children}</main>
      <footer className="bg-[#0B1530] text-slate-300 print:hidden">
        <div className="mx-auto grid max-w-6xl gap-10 px-4 py-14 sm:grid-cols-[1fr_auto_auto] sm:gap-16 sm:px-6">
          <div>
            <Logo light />
            <p className="mt-3 text-sm text-slate-400">求人サイト・旅館・ホテルのAI検索対策</p>
            <p className="mt-3 text-sm text-slate-400">お問い合わせ：{CONTACT.email}</p>
            <p className="mt-8 text-xs text-slate-500">© 2026 AIススメル</p>
          </div>
          <nav aria-label="サービス" className="space-y-2 text-sm">
            <p className="font-semibold text-white">サービス</p>
            <Link href="/ai/jobs" className="block text-slate-400 hover:text-white">
              求人サイトのAI検索対策
            </Link>
            <Link href="/ai/hotel" className="block text-slate-400 hover:text-white">
              旅館・ホテルのAI検索対策
            </Link>
            <Link href="/ai/pricing" className="block text-slate-400 hover:text-white">
              料金（求人サイト向け）
            </Link>
            <Link href="/ai/sample" className="block text-slate-400 hover:text-white">
              レポートの見本
            </Link>
          </nav>
          <nav aria-label="運営" className="space-y-2 text-sm">
            <p className="font-semibold text-white">運営</p>
            <Link href="/ai/about" className="block text-slate-400 hover:text-white">
              運営者について
            </Link>
            <Link href="/ai#apply" className="block text-slate-400 hover:text-white">
              お申し込み
            </Link>
            <Link href="/ai/method" className="block text-slate-400 hover:text-white">
              計測のしかたと進め方
            </Link>
            <Link href="/ai/privacy" className="block text-slate-400 hover:text-white">
              プライバシーポリシー
            </Link>
            <Link href="/ai/legal" className="block text-slate-400 hover:text-white">
              特定商取引法に基づく表記
            </Link>
          </nav>
        </div>
      </footer>
    </div>
  );
}
