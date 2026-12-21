"use client";

import { BookOpen } from "lucide-react";
import * as api from "@/lib/api";
import { useApi } from "@/lib/use-api";
import { CourseCard } from "@/components/course/CourseCard";
import { OfferCards } from "@/components/promo/OfferCards";
import { SuggestedCourses } from "@/components/store/SuggestedCourses";
import { PageHeader } from "@/components/ui/PageHeader";
import { EmptyState, ErrorState, PageSkeleton } from "@/components/ui/States";

export default function MyCoursesPage() {
  const { data: courses, loading, error, reload } = useApi(() => api.courses.getMyCourses(), []);

  return (
    <div className="space-y-8">
      <div className="empty:hidden">
        <OfferCards title="Test your knowledge @ ₹1" subtitle="Attempt a full-length mock test in the real exam pattern for just ₹1." />
      </div>

      <div>
        <PageHeader title="My Courses" subtitle="Courses assigned to your account" />
        {loading ? (
          <PageSkeleton />
        ) : error ? (
          <ErrorState message={error} onRetry={reload} />
        ) : !courses?.length ? (
          <EmptyState
            icon={BookOpen}
            title="No courses yet"
            body="Your purchased course will appear here as soon as our team assigns it to your account. You'll also get a notification."
          />
        ) : (
          <div className="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-3">
            {courses.map((c) => (
              <CourseCard key={c.id} course={c} />
            ))}
          </div>
        )}
      </div>

      {!loading && !error && <SuggestedCourses hasCourses={!!courses?.length} onBought={reload} />}
    </div>
  );
}
