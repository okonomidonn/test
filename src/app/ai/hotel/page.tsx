import type { Metadata } from "next";
import { HotelLanding } from "@/components/ai/hotel-landing";

const title = "AIススメル for ホテル | 旅館・ホテルのAI検索対策";
const description = "旅館・ホテル専門のAI検索対策。ChatGPT・Geminiで御社の宿が理由つきで紹介されているかを調べ、公式サイト・地図・予約サイト・紹介記事の情報を整えます。無料診断あり。";

export const metadata: Metadata = {
  alternates: { canonical: "/ai/hotel" },
  title,
  description,
  openGraph: { title, description, url: "/ai/hotel", images: [{ url: "/ai/img/og-hotel.png", width: 1200, height: 630, alt: "宿も、AIで選ばれる時代へ。AIススメル for ホテル" }] },
  twitter: { card: "summary_large_image", title, description, images: ["/ai/img/og-hotel.png"] },
};

export default function HotelPage() {
  return <HotelLanding />;
}
