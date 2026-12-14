import type { Metadata } from "next";
import { CorporateLanding } from "@/components/ai/corporate-landing";

const title = "AIススメル | ChatGPT・Geminiで選ばれるためのAI検索対策";
const description = "AIススメルは、求人サイト・人材サービスと旅館・ホテル専門のAI検索対策サービスです。ChatGPT・Geminiで御社が理由つきで紹介されるよう、測る・直す・外に広げる・測り直すを続けます。無料診断あり。";

export const metadata: Metadata = {
  alternates: { canonical: "/ai" },
  title,
  description,
  openGraph: { title, description, url: "/ai", images: [{ url: "/ai/img/og-top.png", width: 1200, height: 630, alt: "AIに、選ばれる理由をつくる。AIススメル" }] },
  twitter: { card: "summary_large_image", title, description, images: ["/ai/img/og-top.png"] },
};

export default function AiLandingPage() {
  return <CorporateLanding />;
}
