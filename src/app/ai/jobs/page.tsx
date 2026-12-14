import type { Metadata } from "next";
import { JobsLanding } from "@/components/ai/jobs-landing";

// 求人サイト・人材サービス向けのページ（以前はトップ /ai に置いていた中身）
const title = "求人サイトのAI検索対策 | AIススメル";
const description = "求人サイト・人材サービス専門のAI検索対策。ChatGPT・Geminiで求職者や採用担当者に紹介されているかを実際に聞いて数え、どこを直せば紹介されるかまでお伝えします。";

export const metadata: Metadata = {
  alternates: { canonical: "/ai/jobs" },
  title,
  description,
  openGraph: { title, description, url: "/ai/jobs", images: [{ url: "/ai/img/og.png", width: 1200, height: 630, alt: "求人は、AIで探す時代へ。AIススメル" }] },
  twitter: { card: "summary_large_image", title, description, images: ["/ai/img/og.png"] },
};

export default function JobsPage() {
  return <JobsLanding />;
}
