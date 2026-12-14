import Link from "next/link";
import { FaqCards } from "@/components/ai/hotel-ui";
import { Head, Section, Stat, ZAITO } from "@/components/ai/lp";
import { CONTACT } from "@/lib/contact";

// AIススメルのトップ（/ai）。会社の顔として、何をする会社か・進め方・2つの事業・実績・読みもの・運営者を並べる。
// 参考：サイバーエージェントDXコンサル（進め方の流れ）、コンセント（事業のカードと執筆者つきの読みもの）、
// サイボウズ（数字に時点を書く・読み手ごとに入口を分ける）、LangGenius（ボタンごとに得られるものを書く）、ビットライズ（悩みから入る）。
// 見た目のきまりは lp.tsx と同じ：白地に青1色、見出しに番号を付けない、グラデーションを使わない。

const STEPS = [
  { t: "測る", b: "ChatGPTとGeminiに、お客さまが実際にしそうな質問を何度も聞き、紹介されているかを数えます。" },
  { t: "直す", b: "AIが答えに使えるよう、誰に何を届けるのか・料金・条件などを、公式サイトの文章で伝わる形にします。" },
  { t: "外に広げる", b: "AIが参考にしている紹介記事や地図・予約サイトなどに、正しい情報が載るよう働きかけます。" },
  { t: "測り直す", b: "同じ質問で測り直し、紹介のされ方とAIから来た人の変化を数字でご報告します。" },
];

const SERVICES = [
  {
    href: "/ai/jobs",
    who: "求人サイト・人材サービスを運営している方へ",
    pain: "「おすすめの求人サイトは？」とAIに聞くと、大手や他社ばかり出てくる。",
    body: "地域・職種・働き方などの条件で探す求職者に、御社の求人サイトが理由つきで紹介されるようにします。",
    points: ["条件で探す質問での紹介のされ方を診断", "求人・条件別ページの書き直し", "比較記事への情報提供と毎月の計測"],
    price: "月10万円〜（税別）",
    cta: "求人サイト向けを見る",
  },
  {
    href: "/ai/hotel",
    who: "旅館・ホテルを経営している方へ",
    pain: "「子連れで泊まれる箱根の旅館は？」とAIに聞いても、うちの宿が出てこない。",
    body: "エリア・目的・客層をしぼった質問で、御社の宿が理由つきで紹介されるよう、公式サイト・地図・予約サイトの情報を整えます。",
    points: ["宿の名前とエリア×目的の質問で診断", "公式サイトの主なページの書き直し", "Googleマップ・予約サイトの情報のずれを点検"],
    price: "整備25万円・月3万円〜（税別）",
    cta: "旅館・ホテル向けを見る",
  },
];

const READS = [
  { href: "/ai/method", kind: "解説", title: "計測のしかたと進め方", body: "AIの答えをどう数えるか、数字の意味と限界、作業の範囲をまとめました。", date: "2026.11.08" },
  { href: "/ai/for/jobs/book", kind: "資料（無料）", title: "求人サイトのAI集客はじめてBOOK", body: "AIに紹介される求人サイトになるための仕組みと、選ばれるサイトの共通点、チェックリスト。", date: "2026.11.07" },
  { href: "/ai/sample", kind: "見本", title: "診断レポートの見本", body: "無料診断・月額プランでお届けするレポートの見本です（架空の求人サイト）。", date: "2026.11.08" },
];

const FAQ: [string, string][] = [
  ["AI検索対策とは、何をすることですか？", "ChatGPTやGeminiに「おすすめは？」と聞かれたとき、御社が候補として、理由つきで紹介されるように整える取り組みです。GEO・LLMO・AIOとも呼ばれます。"],
  ["SEO対策とは何が違いますか？", "SEOは検索結果での順位を上げる取り組みです。AI検索対策は、AIが答えをつくるときに参考にする情報を整え、答えの中で紹介されることを目指します。重なる部分も多いので、今のSEOを活かしながら進めます。"],
  ["記事をたくさん書けば、紹介されるようになりますか？", "記事を増やすだけでは、紹介されにくいと考えています。まず今あるページで、誰に何を届けるのか・料金・条件などの事実が伝わるかを直し、AIが参考にしている外のページにも正しい情報が載るようにします。"],
  ["どんな会社が対象ですか？", "いまは、求人サイト・人材サービスと、旅館・ホテルを専門にしています。業種をしぼっているのは、お客さまがAIにする質問と、紹介される理由が業種ごとに違うためです。"],
  ["必ずAIに紹介されるようになりますか？", "AIでの表示や順位、応募数・予約数の保証はできません。AIの答えは毎回変わるため、同じ条件で測り直し、変化を数字でご報告します。"],
  ["無料診断のあとに、契約しないといけませんか？", "いいえ。無料診断だけのご利用も歓迎です。費用がかかるのは、作業の内容と金額にご納得いただき、正式にご依頼いただいてからです。"],
];

const JSON_LD = {
  "@context": "https://schema.org",
  "@graph": [
    {
      "@type": "Organization",
      "@id": "https://www.aisusumeru.com/#org",
      name: "AIススメル",
      url: "https://www.aisusumeru.com/ai",
      logo: "https://www.aisusumeru.com/icon.png",
      email: "info@aisusumeru.com",
      description: "求人サイト・人材サービスと、旅館・ホテル専門のAI検索対策（GEO・LLMO）",
      founder: { "@type": "Person", name: "鳥居潤" },
      makesOffer: [
        { "@type": "Offer", itemOffered: { "@type": "Service", name: "求人サイトのAI検索対策", url: "https://www.aisusumeru.com/ai/jobs" } },
        { "@type": "Offer", itemOffered: { "@type": "Service", name: "AIススメル for ホテル（旅館・ホテルのAI検索対策）", url: "https://www.aisusumeru.com/ai/hotel" } },
      ],
    },
    {
      "@type": "FAQPage",
      mainEntity: FAQ.map(([q, a]) => ({ "@type": "Question", name: q, acceptedAnswer: { "@type": "Answer", text: a } })),
    },
  ],
};

export function CorporateLanding() {
  return (
    <div className="-mb-8 -mt-8">
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(JSON_LD) }} />

      {/* ファーストビュー：何をする会社かを一文で。ボタンは2つにして、それぞれで得られるものを書く */}
      <section className="relative ml-[calc(50%-50vw)] w-screen overflow-hidden bg-brand text-white">
        <div className="relative mx-auto grid max-w-6xl items-center gap-12 px-4 pb-16 pt-14 sm:px-6 sm:pb-20 sm:pt-20 lg:grid-cols-[1.1fr_1fr]">
          <div>
            <p className="palt text-sm font-bold text-blue-200">ChatGPT・GeminiのAI検索対策</p>
            <h1 className="mt-4 text-[2.25rem] font-black leading-[1.2] min-[400px]:text-[2.5rem] sm:text-[3.5rem] xl:text-[3.875rem]">
              AIに、
              <br />
              <span className="whitespace-nowrap">選ばれる理由を</span>
              <br />
              つくる。
            </h1>
            <p className="mt-6 max-w-xl leading-relaxed text-blue-50 sm:text-lg">
              ChatGPTやGeminiで「おすすめは？」と聞かれたとき、御社が理由つきで紹介されるように。AIススメルは、求人サイトと旅館・ホテル専門のAI検索対策サービスです。
            </p>
            <div className="mt-9 grid gap-3 sm:grid-cols-2">
              <Link href="/ai#apply" className="group flex min-h-16 flex-col justify-center rounded-md bg-white px-6 py-3 text-brand shadow-[0_8px_24px_rgba(0,0,0,0.18)] transition hover:-translate-y-0.5 hover:bg-blue-50">
                <span className="flex items-center justify-between text-lg font-bold">無料で診断する<span aria-hidden className="transition group-hover:translate-x-1">→</span></span>
                <span className="text-xs text-slate-600">今の紹介のされ方と、最初に直す3つ</span>
              </Link>
              <Link href="/ai#how" className="group flex min-h-16 flex-col justify-center rounded-md border border-white/60 px-6 py-3 transition hover:bg-white/10">
                <span className="flex items-center justify-between text-lg font-bold">進め方を見る<span aria-hidden className="transition group-hover:translate-y-0.5">↓</span></span>
                <span className="text-xs text-blue-100">測る・直す・外に広げる・測り直す</span>
              </Link>
            </div>
          </div>

          {/* 2つの事業で、AIにされる質問の例 */}
          <div className="space-y-3">
            {[
              { k: "求人サイト", q: "大阪で、未経験から始められる在宅のバイトを探せるサイトは？" },
              { k: "旅館・ホテル", q: "箱根で、子連れで泊まれる露天風呂付き客室の旅館は？" },
            ].map((x) => (
              <div key={x.k} className="rounded-lg bg-white p-5 text-slate-900 shadow-[0_24px_60px_rgba(0,0,0,0.25)] sm:p-6">
                <p className="text-xs font-bold text-brand">{x.k}で、AIにされる質問</p>
                <p className="palt mt-2 font-bold leading-relaxed">「{x.q}」</p>
                <p className="mt-3 border-t border-slate-200 pt-3 text-sm text-slate-600">→ この答えに、御社が理由つきで入るように。</p>
              </div>
            ))}
            <p className="text-center text-xs text-blue-100">質問の例です。</p>
          </div>
        </div>
      </section>

      {/* 進め方：4つの流れ（番号は付けず、矢印でつなぐ） */}
      <Section id="how">
        <Head title={<>1回直して、<br />終わりにしない。</>} desc="AIの答えは毎回変わります。測って、直して、外にも広げて、また測る。この流れを、2つの事業で同じように回します。" />
        <ol className="mt-10 grid gap-3 lg:grid-cols-4">
          {STEPS.map((s, i) => (
            <li key={s.t} className="relative rounded-md bg-[#F1F6FE] p-6 lg:p-7">
              <p className="palt text-2xl font-bold text-brand">{s.t}</p>
              <p className="mt-3 text-sm leading-relaxed text-slate-700">{s.b}</p>
              {i < STEPS.length - 1 && (
                <span aria-hidden className="absolute -bottom-3 left-1/2 z-10 grid h-6 w-6 -translate-x-1/2 place-items-center rounded-full bg-white text-sm text-brand ring-1 ring-slate-200 lg:-right-3 lg:bottom-auto lg:left-auto lg:top-1/2 lg:-translate-y-1/2 lg:translate-x-0">
                  <span className="lg:hidden">↓</span><span className="hidden lg:inline">→</span>
                </span>
              )}
            </li>
          ))}
        </ol>
      </Section>

      {/* 2つの事業：読み手ごとに入口を分け、悩みの一文から入る */}
      <Section id="services" tone="soft">
        <Head title={<>業種をしぼって、<br />深く。</>} desc="お客さまがAIにする質問も、紹介される理由も、業種ごとに違います。だから、2つの業種に専門をしぼっています。" />
        <div className="mt-10 grid gap-3 lg:grid-cols-2">
          {SERVICES.map((s) => (
            <Link key={s.href} href={s.href} className="group flex flex-col rounded-lg bg-white p-7 ring-1 ring-slate-200 transition hover:-translate-y-0.5 hover:shadow-[0_16px_40px_rgba(15,37,89,0.12)] sm:p-9">
              <p className="text-sm font-bold text-brand">{s.who}</p>
              <p className="palt mt-3 text-xl font-bold leading-snug text-slate-900 sm:text-2xl">{s.pain}</p>
              <p className="mt-4 leading-relaxed text-slate-700">{s.body}</p>
              <ul className="mt-5 flex-1 space-y-2 text-sm text-slate-700">
                {s.points.map((p) => (
                  <li key={p} className="flex gap-2"><span aria-hidden className="text-brand">✓</span>{p}</li>
                ))}
              </ul>
              <p className="mt-6 text-sm font-bold text-slate-500">{s.price}</p>
              <span className="mt-4 inline-flex items-center justify-between border-t border-slate-200 pt-4 font-bold text-slate-900">
                {s.cta}
                <span aria-hidden className="grid h-10 w-10 place-items-center rounded-full bg-brand text-white transition group-hover:translate-x-1">→</span>
              </span>
            </Link>
          ))}
        </div>
      </Section>

      {/* 実績：数字には時点と条件を書く */}
      <Section id="case" tone="navy">
        <Head light title={<>自分たちのサイトで、<br />まず試しています。</>} desc="運営する大学生向けの在宅求人サイト「zaito」で、同じやり方を続けています。" />
        <div className="mt-10 grid gap-3 sm:grid-cols-3">
          {[
            { label: "来た人のうち、ChatGPTから", value: "35.5", unit: "%", sub: ZAITO.users.n },
            { label: "応募ページへ進んだうち、ChatGPTから", value: "48.7", unit: "%", sub: ZAITO.events.n },
            { label: "ChatGPTから来た人", pre: "約", value: "7", unit: "倍", sub: ZAITO.growthUsers },
          ].map((c) => (
            <div key={c.label} className="rounded-md bg-white p-6 text-slate-900">
              <p className="palt text-sm font-bold text-slate-800">{c.label}</p>
              <div className="mt-3"><Stat pre={c.pre} value={c.value} unit={c.unit} /></div>
              <p className="mt-2 text-xs text-slate-500">{c.sub}</p>
            </div>
          ))}
        </div>
        <p className="mt-4 text-xs leading-relaxed text-blue-100">※{ZAITO.period}。{ZAITO.note}</p>
      </Section>

      {/* 読みもの：執筆者と日付を付ける */}
      <Section id="read">
        <Head title="読みもの・資料" desc="AI検索対策の考え方や、計測のしかたを公開しています。" />
        <ul className="mt-10 grid gap-3 lg:grid-cols-3">
          {READS.map((r) => (
            <li key={r.href}>
              <Link href={r.href} className="group flex h-full flex-col rounded-lg p-6 ring-1 ring-slate-200 transition hover:bg-[#F5F8FD]">
                <p className="text-xs font-bold text-brand">{r.kind}</p>
                <p className="palt mt-2 text-lg font-bold text-slate-900 group-hover:text-brand">{r.title}</p>
                <p className="mt-2 flex-1 text-sm leading-relaxed text-slate-600">{r.body}</p>
                <p className="mt-5 border-t border-slate-200 pt-3 text-xs text-slate-500">鳥居潤（AIススメル代表）・<span className="font-num">{r.date}</span></p>
              </Link>
            </li>
          ))}
        </ul>
      </Section>

      {/* 運営者 */}
      <Section tone="soft">
        <div className="grid gap-8 rounded-lg bg-white p-7 ring-1 ring-slate-200 sm:p-10 lg:grid-cols-[0.8fr_1.2fr] lg:items-center">
          <div>
            <p className="text-sm font-bold text-brand">運営者</p>
            <p className="palt mt-2 text-2xl font-bold text-slate-900">{CONTACT.seller}　代表 {CONTACT.representative}</p>
            <Link href="/ai/about" className="mt-5 inline-flex items-center gap-2 text-sm font-bold text-slate-900 underline-offset-4 hover:underline">運営者について詳しく<span aria-hidden>→</span></Link>
          </div>
          <p className="leading-relaxed text-slate-700">
            求人サイト「zaito」を自分たちで運営し、ChatGPTから人が来るようになるまでを試してきました。その経験をもとに、求人サイトと旅館・ホテルのAI検索対策をお手伝いしています。AIに紹介されることを約束するのではなく、測って、直して、変化を数字でお見せすることを大切にしています。
          </p>
        </div>
      </Section>

      {/* よくある質問 */}
      <Section id="faq">
        <div className="grid gap-10 lg:grid-cols-[0.6fr_1.4fr]">
          <Head title="よくある質問" />
          <FaqCards items={FAQ} />
        </div>
      </Section>

      {/* 申し込み：事業を選んでから無料診断へ */}
      <Section id="apply" tone="navy">
        <Head light center title="無料診断は、事業を選んでから。" desc="URLを送るだけ。3営業日以内に、今の紹介のされ方と、最初に直す3つをお届けします。" />
        <div className="mx-auto mt-10 grid max-w-4xl gap-3 md:grid-cols-2">
          {[
            { href: "/ai/jobs#apply", k: "求人サイト・人材サービス", t: "求人サイトの無料診断" },
            { href: "/ai/hotel#apply", k: "旅館・ホテル", t: "旅館・ホテルの無料診断" },
          ].map((x) => (
            <Link key={x.href} href={x.href} className="group flex min-h-28 items-center justify-between gap-4 rounded-md bg-white px-7 py-6 text-slate-900 transition hover:-translate-y-0.5 hover:shadow-[0_12px_32px_rgba(0,0,0,0.25)]">
              <span>
                <span className="block text-sm font-bold text-slate-500">{x.k}</span>
                <span className="palt mt-1 block text-xl font-bold text-brand sm:text-2xl">{x.t}</span>
              </span>
              <span aria-hidden className="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-brand text-lg font-bold text-white transition group-hover:translate-x-1">→</span>
            </Link>
          ))}
        </div>
      </Section>
    </div>
  );
}
