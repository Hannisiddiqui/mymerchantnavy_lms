/**
 * Student doubts API client.
 * Communicates with backend/routes/api.php: DoubtController.
 */
import type { DoubtCourse, DoubtItem, DoubtReply } from "@/types";
import { request } from "./client";

export interface DoubtsMetaResponse {
  courses: DoubtCourse[];
  beta_enabled: boolean;
}

export async function getMeta(): Promise<DoubtsMetaResponse> {
  return request<DoubtsMetaResponse>("/doubts/meta");
}

export async function list(status?: string): Promise<DoubtItem[]> {
  const query = status ? `?status=${encodeURIComponent(status)}` : "";
  return request<DoubtItem[]>(`/doubts${query}`);
}

export async function get(id: number): Promise<DoubtItem> {
  return request<DoubtItem>(`/doubts/${id}`);
}

export async function create(data: FormData): Promise<DoubtItem> {
  return request<DoubtItem>("/doubts", {
    method: "POST",
    body: data,
  });
}

export async function reply(doubtId: number, data: FormData): Promise<DoubtReply> {
  return request<DoubtReply>(`/doubts/${doubtId}/reply`, {
    method: "POST",
    body: data,
  });
}

export interface BetaStatusResponse {
  doubts: {
    is_live: boolean;
    beta_enabled: boolean;
    status: string;
    admin_url: string;
  };
}

export async function getBetaStatus(): Promise<BetaStatusResponse> {
  return request<BetaStatusResponse>("/beta/status");
}

export async function approveDoubtsLive(): Promise<{ success: boolean; is_live: boolean; message: string; admin_url: string }> {
  return request<{ success: boolean; is_live: boolean; message: string; admin_url: string }>("/beta/approve-doubts", {
    method: "POST",
  });
}

export async function toggleDoubtsLive(live?: boolean): Promise<{ success: boolean; is_live: boolean; message: string; admin_url: string }> {
  return request<{ success: boolean; is_live: boolean; message: string; admin_url: string }>("/beta/toggle-doubts", {
    method: "POST",
    body: JSON.stringify(typeof live === "boolean" ? { live } : {}),
  });
}
