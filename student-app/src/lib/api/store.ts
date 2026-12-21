import { request } from "./client";

/** A course on sale (the same list the mobile app's Buy tab shows). */
export interface StoreCourse {
  id: number;
  title: string;
  description: string | null;
  price: number;
  currency: string;
  validity: string;
  owned: boolean;
  canBuyOnline: boolean;
}

export interface CheckoutOrder {
  free: boolean;
  paymentId: number;
  orderId: string | null;
  amount: number;
  currency: string;
  keyId: string | null;
  name: string;
  description: string;
}

export function list(): Promise<StoreCourse[]> {
  return request<StoreCourse[]>("/store/courses");
}

export function order(courseId: number): Promise<CheckoutOrder> {
  return request<CheckoutOrder>("/checkout/order", { method: "POST", body: JSON.stringify({ courseId }) });
}

export function verify(payload: { razorpay_order_id: string; razorpay_payment_id: string; razorpay_signature: string }) {
  return request<{ paymentId: number; receiptNo: string; status: string }>("/checkout/verify", {
    method: "POST",
    body: JSON.stringify(payload),
  });
}
