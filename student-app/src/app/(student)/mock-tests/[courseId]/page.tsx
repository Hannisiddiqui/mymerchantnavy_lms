"use client";

import { useParams } from "next/navigation";
import { ClipboardList } from "lucide-react";
import * as api from "@/lib/api";
import { useApi } from "@/lib/use-api";
import { MockTestFolderCard } from "@/components/course/MockTestFolderCard";
import { TestCard } from "@/components/test/TestCard";
import { PageHeader } from "@/components/ui/PageHeader";
import { EmptyState, ErrorState, PageSkeleton } from "@/components/ui/States";

/** Step 2: only the mock tests of the chosen course organized by folders and standalone cards. */
export default function CourseMockTestsPage() {
  const { courseId } = useParams<{ courseId: string }>();
  const { data, loading, error, reload } = useApi(async () => {
    const course = await api.courses.getCourse(Number(courseId));
    return { course };
  }, [courseId]);

  if (loading) return <PageSkeleton />;
  if (error || !data?.course) return <ErrorState message={error ?? "Course not found"} onRetry={reload} />;

  const mockItems = (data.course.curriculum || []).filter(
    (item) => item.kind === "mock_test_folder" || item.kind === "test"
  );

  return (
    <>
      <PageHeader
        title={data.course.title}
        subtitle="Mock tests — attempt as many times as you like"
        crumbs={[{ label: "Mock Tests", href: "/mock-tests" }, { label: data.course.title }]}
      />
      {mockItems.length === 0 ? (
        <EmptyState icon={ClipboardList} title="No mock tests in this course yet" />
      ) : (
        <div className="space-y-4">
          {mockItems.map((item) => {
            if (item.kind === "mock_test_folder") {
              return <MockTestFolderCard key={`f-${item.folder.id}`} folder={item.folder} defaultExpanded={false} />;
            }
            return <TestCard key={`t-${item.test.id}`} test={item.test} />;
          })}
        </div>
      )}
    </>
  );
}
