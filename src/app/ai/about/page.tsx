import type { Metadata } from "next";
import Link from "next/link";
import { Head, Section } from "@/components/ai/lp";
import { CONTACT } from "@/lib/contact";

export const metadata: Metadata = {
  alternates: { canonical: "/ai/about" },
  title: "運営者について | AIススメル",
  description: "AIススメルの運営者（代表：鳥居潤）と、運営しているサービス（求人サイト向け・旅館・ホテル向けのAI検索対策、求人サイトzaito）の紹介です。",
};

// 運営者と、運営しているサービスの関係を本文で書く（AIが「誰が何を運営しているか」を取り違えないように）
const SERVICES: [string, string, string | null][] = [
  ["求人サイトのAI検索対策", "求人サイト・人材サービス向け。ChatGPT・Geminiで求職者や採用担当者に紹介されるよう、紹介のされ方を測り、ページと外での紹介のされ方を整えます。", "/ai/jobs"],
  ["AIススメル for ホテル", "旅館・ホテル向け。エリア・目的・客層をしぼった質問で宿が紹介されるよう、公式サイト・Googleマップ・予約サイト・紹介記事の情報を整えます。", "/ai/hotel"],
  ["zaito", "大学生向けの在宅アルバイトの求人サイト。AIススメルのやり方を、自分たちのサイトでまず試しています。", null],
];

const JSON_LD = {
  "@context": "https://schema.org",
  "@type": "AboutPage",
  url: "https://www.aisusumeru.com/ai/about",
  mainEntity: {
    "@type": "Organization",
    "@id": "https://www.aisusumeru.com/#org",
    name: "AIススメル",
    url: "https://www.aisusumeru.com/ai",
    email: "info@aisusumeru.com",
    founder: { "@type": "Person", name: "鳥居潤" },
  },
};

export default function AboutPage() {
  return (
    <div className="-mb-8 -mt-8">
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(JSON_LD) }} />
      <Section>
        <Head title="運営者について" desc="AIススメルは、求人サイトと旅館・ホテル専門のAI検索対策サービスです。" />
        <dl className="mt-10 divide-y divide-slate-200 border-y border-slate-200">
          {[
            ["名称", CONTACT.seller],
            ["代表", CONTACT.representative],
            ["事業", "ChatGPT・GeminiなどのAI検索で、企業やサービスが紹介されるための支援（AI検索対策・GEO・LLMO）"],
            ["専門の業種", "求人サイト・人材サービス／旅館・ホテル"],
            ["お問い合わせ", CONTACT.email],
          ].map(([k, v]) => (
            <div key={k} className="grid gap-1 py-5 sm:grid-cols-[10rem_1fr] sm:gap-6">
              <dt className="font-bold text-slate-500">{k}</dt>
              <dd className="text-slate-900">{v}</dd>
            </div>
          ))}
        </dl>
        <p className="mt-3 text-sm text-slate-500">
          所在地などは<Link href="/ai/legal" className="font-semibold text-brand underline">特定商取引法に基づく表記</Link>をご覧ください。
        </p>
      </Section>

      <Section tone="soft">
        <Head title="運営しているサービス" />
        <ul className="mt-10 grid gap-3 lg:grid-cols-3">
          {SERVICES.map(([name, body, href]) => (
            <li key={name} className="flex flex-col rounded-lg bg-white p-6 ring-1 ring-slate-200">
              <p className="palt text-lg font-bold text-slate-900">{name}</p>
              <p className="mt-2 flex-1 text-sm leading-relaxed text-slate-700">{body}</p>
              {href && <Link href={href} className="mt-5 inline-flex items-center gap-2 text-sm font-bold text-brand">詳しく見る<span aria-hidden>→</span></Link>}
            </li>
          ))}
        </ul>
      </Section>

      <Section>
        <Head title="大切にしていること" />
        <div className="mt-8 max-w-3xl space-y-4 leading-relaxed text-slate-700">
          <p>AIの答えは毎回変わります。だから「必ず紹介されます」とは言いません。同じ質問で何度も測り、直したことで何が変わったのかを、数字でお見せします。</p>
          <p>記事をたくさん増やすより先に、今あるページで、誰に何を届けるのか・料金・条件などの事実が伝わるかを直します。外への働きかけも、正しい情報を届けることに限ります。偽の口コミや、広告と分からない宣伝は行いません。</p>
        </div>
      </Section>
    </div>
  );
}
