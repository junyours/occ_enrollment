import React, { useState, useEffect, useRef } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, usePage, router } from "@inertiajs/react";
import axios from "axios";
import { Card, CardHeader, CardContent } from "@/Components/ui/card";
import { Button } from "@/Components/ui/button";
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
  AlertDialogDescription,
} from "@/Components/ui/alert-dialog";
import { Skeleton } from "@/Components/ui/skeleton";
import { useToast } from "@/hooks/use-toast";
import { cn } from "@/Lib/Utils";
import { ChevronDown, ChevronRight, RefreshCw } from "lucide-react";

const PAGE =
  "px-4 py-12 mx-auto space-y-6 max-w-7xl dark:bg-gray-900 dark:text-white";

// A question and its five ratings: a table row on a computer. On phones and
// tablets the ratings go under the question, each with what it means.
const QUESTION =
  "border-b dark:border-gray-600 py-3 lg:grid lg:grid-cols-[1fr_repeat(5,_4rem)] lg:items-center";
const RATINGS = "grid grid-cols-5 mt-2 lg:contents";

function StudentQuestionnaire() {
  const {
    evaluation,
    criteria = [],
    isPreview = false,
    answers: initialAnswers = {},
    feedback = null,
  } = usePage().props;

  const { toast } = useToast();

  const MIN_FEEDBACK_WORDS = 10;

  const [answers, setAnswers] = useState({});
  const [strengths, setStrengths] = useState("");
  const [weaknesses, setWeaknesses] = useState("");
  const [anonymous, setAnonymous] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [showConfirm, setShowConfirm] = useState(false);
  // "loading", "ready" or "failed". The questions show only once the saved
  // draft is in, or it would replace what the student has just answered.
  const [draftState, setDraftState] = useState(isPreview ? "ready" : "loading");

  const strengthsRef = useRef(null);
  const weaknessesRef = useRef(null);

  const [openSections, setOpenSections] = useState(() =>
    Object.fromEntries(criteria.map((c) => [c.id, true]))
  );

  const ratingDescriptions = {
    1: "Strongly Disagree",
    2: "Disagree",
    3: "Neutral",
    4: "Agree",
    5: "Strongly Agree",
  };

  const countWords = (text) => {
    if (!text || !text.trim()) return 0;
    return text.trim().split(/\s+/).filter(Boolean).length;
  };

  const totalQuestions = criteria.reduce(
    (sum, c) => sum + c.questions.length,
    0
  );
  const answeredCount = Object.keys(answers).length;

  const strengthsWordCount = countWords(strengths);
  const weaknessesWordCount = countWords(weaknesses);

  const strengthsCharCount = strengths.length;
  const weaknessesCharCount = weaknesses.length;

  const isStrengthsValid =
    strengths.trim() !== "" && strengthsWordCount >= MIN_FEEDBACK_WORDS;
  const isWeaknessesValid =
    weaknesses.trim() !== "" && weaknessesWordCount >= MIN_FEEDBACK_WORDS;

  const filledExtras = isStrengthsValid && isWeaknessesValid;

  const progressPercent =
    totalQuestions > 0
      ? Math.round(
          ((answeredCount + (filledExtras ? 2 : 0)) / (totalQuestions + 2)) *
            100
        )
      : 0;

  // Load answers from DB
  useEffect(() => {
    if (isPreview) {
      setAnswers(initialAnswers || {});
      setStrengths(feedback?.strengths || "");
      setWeaknesses(feedback?.weaknesses || "");
      setAnonymous(feedback?.anonymous || false);
      return;
    }
    if (draftState !== "loading") return;

    let left = false;
    axios
      .get(
        `/student/evaluation/draft/${evaluation.evaluation_id}/${evaluation.student_subject_id}`
      )
      .then((res) => {
        if (left) return;
        const draft = res.data;
        if (draft) {
          setAnswers(draft.answers || {});
          setStrengths(draft.strengths || "");
          setWeaknesses(draft.weaknesses || "");
          setAnonymous(draft.anonymous || false);
        }
        setDraftState("ready");
      })
      .catch((err) => {
        if (left) return;
        console.error("Failed to load draft", err);
        setDraftState("failed");
      });

    return () => {
      left = true;
    };
  }, [
    evaluation.evaluation_id,
    evaluation.student_subject_id,
    isPreview,
    draftState,
  ]);

  // Auto-save unless preview, before the draft is in, or while it's being submitted
  useEffect(() => {
    if (isPreview || submitting || draftState !== "ready") return;

    const timeout = setTimeout(() => {
      if (answeredCount > 0 || strengths || weaknesses) {
        axios
          .post(route("student.evaluation.draft.save"), {
            evaluation_id: evaluation.evaluation_id,
            student_subject_id: evaluation.student_subject_id,
            answers,
            strengths,
            weaknesses,
            anonymous,
          })
          .then(() => {
            toast({
              title: "Draft Saved",
              description: "Your answers have been saved.",
              position: "top-right",
            });
          })
          .catch((error) => {
            toast({
              title: "Error",
              // Closed or already submitted: the server says which.
              description: [404, 409].includes(error.response?.status)
                ? error.response.data.message
                : "Failed to save draft.",
              variant: "destructive",
              position: "top-right",
            });
          });
      }
    }, 1000);

    return () => clearTimeout(timeout);
  }, [answers, strengths, weaknesses, anonymous, submitting, draftState]);

  const handleAnswerChange = (questionId, value) => {
    if (!isPreview) {
      setAnswers((prev) => ({ ...prev, [questionId]: value }));
    }
  };

  const handleSubmit = () => {
    const missing = criteria.flatMap((c) =>
      c.questions.filter((q) => !answers[q.id])
    );

    if (missing.length > 0) {
      const firstMissing = document.querySelector(
        `input[name='question_${missing[0].id}']`
      );
      firstMissing?.scrollIntoView({ behavior: "smooth", block: "center" });
      firstMissing?.focus();

      toast({
        title: "Incomplete",
        description: "Please answer all questions before submitting.",
        variant: "destructive",
      });
      return;
    }

    if (!strengths.trim()) {
      strengthsRef.current?.scrollIntoView({
        behavior: "smooth",
        block: "center",
      });
      strengthsRef.current?.focus();

      toast({
        title: "Missing Strengths",
        description: "Please provide feedback on strengths.",
        variant: "destructive",
      });
      return;
    }

    if (strengthsWordCount < MIN_FEEDBACK_WORDS) {
      strengthsRef.current?.scrollIntoView({
        behavior: "smooth",
        block: "center",
      });
      strengthsRef.current?.focus();

      toast({
        title: "Strengths feedback too short",
        description: `Please enter at least ${MIN_FEEDBACK_WORDS} words for strengths.`,
        variant: "destructive",
      });
      return;
    }

    if (!weaknesses.trim()) {
      weaknessesRef.current?.scrollIntoView({
        behavior: "smooth",
        block: "center",
      });
      weaknessesRef.current?.focus();

      toast({
        title: "Missing Weaknesses",
        description: "Please provide feedback on weaknesses.",
        variant: "destructive",
      });
      return;
    }

    if (weaknessesWordCount < MIN_FEEDBACK_WORDS) {
      weaknessesRef.current?.scrollIntoView({
        behavior: "smooth",
        block: "center",
      });
      weaknessesRef.current?.focus();

      toast({
        title: "Weaknesses feedback too short",
        description: `Please enter at least ${MIN_FEEDBACK_WORDS} words for weaknesses.`,
        variant: "destructive",
      });
      return;
    }

    setShowConfirm(true);
  };

  const handleSubmitConfirmed = () => {
    setShowConfirm(false);
    setSubmitting(true);

    router.post(
      route("student.evaluation.submit"),
      {
        evaluation_id: evaluation.evaluation_id,
        student_subject_id: evaluation.student_subject_id,
        answers,
        strengths,
        weaknesses,
        anonymous,
      },
      {
        onSuccess: () => {
          toast({
            title: "Evaluation Submitted",
            description: "Your evaluation was successfully submitted.",
            variant: "success",
            position: "top",
          });
        },
        onError: (errors) => {
          toast({
            title: "Submission Failed",
            description: errors.error || Object.values(errors)[0] || "Something went wrong.",
            variant: "destructive",
            position: "top",
          });
        },
        onFinish: () => setSubmitting(false),
      }
    );
  };

  const toggleAll = (expand = true) => {
    setOpenSections(Object.fromEntries(criteria.map((c) => [c.id, expand])));
  };

  const getCounterColor = (wordCount, text) => {
    if (!text.trim()) return "text-gray-500 dark:text-gray-400";
    if (wordCount < MIN_FEEDBACK_WORDS) return "text-red-600 dark:text-red-400";
    return "text-green-600 dark:text-green-400";
  };

  const getTextareaBorder = (wordCount, text) => {
    if (!text.trim()) return "border-gray-300 dark:border-gray-600";
    if (wordCount < MIN_FEEDBACK_WORDS)
      return "border-red-500 focus:ring-red-500 focus:border-red-500";
    return "border-green-500 focus:ring-green-500 focus:border-green-500";
  };

  const heading = (
    <>
      <h1 className="mb-4 text-2xl font-bold text-blue-800 dark:text-blue-300">
        Student Evaluation Questionnaire
      </h1>

      <div className="flex justify-between p-4 bg-white border border-gray-300 rounded shadow dark:bg-gray-800 dark:border-gray-600">
        <p className="font-medium">
          Faculty:{" "}
          <span className="font-bold">
            {evaluation.instructor_first_name}{" "}
            {evaluation.instructor_last_name}
          </span>
        </p>
        <p className="font-medium">
          Subject:{" "}
          <span className="font-bold">
            {evaluation.subject_code} - {evaluation.subject_title}
          </span>
        </p>
      </div>

      <div className="relative hidden p-4 border border-blue-200 rounded shadow lg:block dark:border-blue-700 bg-blue-50 dark:bg-blue-900">
        <h2 className="absolute px-6 font-semibold text-blue-700 -top-3 left-4 bg-blue-50 dark:bg-blue-900 text-large">
          Rating Legend
        </h2>
        <div className="grid grid-cols-5 gap-4 mt-2 text-sm font-bold text-center text-gray-800 dark:text-gray-200">
          <span>5 - Strongly Agree</span>
          <span>4 - Agree</span>
          <span>3 - Neutral</span>
          <span>2 - Disagree</span>
          <span>1 - Strongly Disagree</span>
        </div>
      </div>
    </>
  );

  if (draftState !== "ready") {
    return (
      <>
        <Head title="Faculty Evaluation Questionnaire" />

        <div className={PAGE}>
          {heading}
          {draftState === "loading" ? (
            <QuestionsSkeleton criteria={criteria} />
          ) : (
            <Card className="border dark:border-gray-700">
              <CardContent className="flex flex-col items-center gap-3 py-12 text-center">
                <h2 className="text-lg font-bold">
                  Couldn’t load your saved answers
                </h2>
                <p className="text-sm text-gray-600 dark:text-gray-300">
                  Check your connection, then try again.
                </p>
                <Button
                  variant="outline"
                  className="flex items-center gap-2"
                  onClick={() => setDraftState("loading")}
                >
                  <RefreshCw className="w-4 h-4" />
                  Try again
                </Button>
              </CardContent>
            </Card>
          )}
        </div>
      </>
    );
  }

  return (
    <>
      <Head title="Faculty Evaluation Questionnaire" />

      <div className={PAGE}>
        {heading}

        {/* Stays under the top bar while scrolling: with the button on a
            computer, without it on small screens. */}
        <div className="contents lg:flex lg:items-center lg:gap-4 lg:sticky lg:top-14 lg:z-20 lg:-mx-4 lg:px-4 lg:py-3 lg:bg-background lg:dark:bg-gray-900">
          <div className="sticky z-20 px-4 py-2 mt-4 -mx-4 top-14 bg-background dark:bg-gray-900 lg:static lg:flex-1 lg:p-0 lg:m-0">
            <div className="flex justify-between gap-2 mb-1 text-xs lg:text-sm">
              <span>
                <span className="hidden lg:inline">Progress: </span>
                {answeredCount} / {totalQuestions} questions,
                {isStrengthsValid ? " ✓ Strengths," : " ✗ Strengths,"}
                {isWeaknessesValid ? " ✓ Weaknesses" : " ✗ Weaknesses"}
              </span>
              <span className="font-semibold">{progressPercent}%</span>
            </div>
            <div className="w-full h-3 overflow-hidden bg-gray-200 rounded-full dark:bg-gray-700">
              <div
                className="h-3 transition-all duration-300 bg-blue-500 rounded-full"
                style={{ width: `${progressPercent}%` }}
              />
            </div>
          </div>

          <Button
            variant="outline"
            className="flex items-center gap-2 mx-auto mt-4 w-fit lg:m-0"
            onClick={() => {
              const anyClosed = Object.values(openSections).some(
                (isOpen) => !isOpen
              );
              toggleAll(anyClosed);
            }}
          >
            {Object.values(openSections).some((isOpen) => !isOpen) ? (
              <>
                <ChevronRight className="w-4 h-4" />
                Expand All
              </>
            ) : (
              <>
                <ChevronDown className="w-4 h-4" />
                Collapse All
              </>
            )}
          </Button>
        </div>

        {criteria.map((c) => (
          <Card key={c.id} className="border dark:border-gray-700">
            <CardHeader
              className="px-4 py-2 space-y-2 bg-gray-100 rounded-t dark:bg-gray-800"
              onClick={() =>
                setOpenSections((prev) => ({ ...prev, [c.id]: !prev[c.id] }))
              }
            >
              <div className="flex items-center justify-between cursor-pointer">
                <h2 className="text-lg font-bold">{c.title}</h2>
                <span>{openSections[c.id] ? "−" : "+"}</span>
              </div>

              <div className="hidden lg:grid grid-cols-[1fr_repeat(5,_4rem)] items-center bg-gray-200 dark:bg-gray-700 rounded px-2 py-1 text-sm font-semibold">
                <span></span>
                {[5, 4, 3, 2, 1].map((num) => (
                  <span key={num} className="text-center">
                    {num}
                  </span>
                ))}
              </div>
            </CardHeader>

            {openSections[c.id] && (
              <CardContent className="px-3 pt-4 lg:px-6">
                {c.questions.map((q, index) => (
                  <div
                    key={q.id}
                    className={`${QUESTION} ${
                      !answers[q.id]
                        ? "bg-red-50 dark:bg-red-900/30 border-l-4 border-red-500 font-semibold"
                        : ""
                    }`}
                  >
                    <p className="pl-2 font-medium">
                      {index + 1}. {q.question_text}
                    </p>

                    <div className={RATINGS}>
                      {[5, 4, 3, 2, 1].map((opt) => (
                        <label
                          key={opt}
                          className={cn(
                            "flex flex-col items-center gap-1 px-0.5 py-2 text-center rounded-md lg:flex-row lg:justify-center lg:px-2 lg:py-0",
                            !isPreview && "cursor-pointer",
                            answers[q.id] === opt &&
                              "bg-blue-100 dark:bg-blue-900 lg:bg-transparent lg:dark:bg-transparent"
                          )}
                        >
                          <input
                            type="radio"
                            className="w-5 h-5 lg:w-auto lg:h-auto"
                            name={`question_${q.id}`}
                            value={opt}
                            checked={answers[q.id] === opt}
                            onChange={() => handleAnswerChange(q.id, opt)}
                            disabled={isPreview}
                            title={ratingDescriptions[opt]}
                          />
                          <span className="text-sm font-bold lg:hidden">
                            {opt}
                          </span>
                          <span className="text-[11px] font-normal leading-tight lg:hidden">
                            {ratingDescriptions[opt]}
                          </span>
                        </label>
                      ))}
                    </div>
                  </div>
                ))}
              </CardContent>
            )}
          </Card>
        ))}

        <div className="grid grid-cols-1 gap-6 mt-4 md:grid-cols-2">
          <div className="p-4 bg-white border rounded-lg shadow-sm dark:bg-gray-800 dark:border-gray-700">
            <label className="flex items-center justify-between mb-2 font-medium">
              <span>Strengths</span>
              <span
                className={`text-sm font-medium ${getCounterColor(
                  strengthsWordCount,
                  strengths
                )}`}
              >
                {strengthsWordCount} / {MIN_FEEDBACK_WORDS}+ words
              </span>
            </label>

            <textarea
              ref={strengthsRef}
              className={`w-full p-3 border rounded-lg dark:bg-gray-900 focus:outline-none focus:ring-2 transition ${getTextareaBorder(
                strengthsWordCount,
                strengths
              )}`}
              rows="5"
              value={strengths}
              onChange={(e) => !isPreview && setStrengths(e.target.value)}
              disabled={isPreview}
              placeholder="Write at least 10 words about the instructor's strengths..."
            />

            <div className="flex items-center justify-between mt-2 text-xs">
              <span
                className={`${getCounterColor(
                  strengthsWordCount,
                  strengths
                )}`}
              >
                {!strengths.trim()
                  ? "Please provide your feedback."
                  : strengthsWordCount < MIN_FEEDBACK_WORDS
                  ? `Minimum ${MIN_FEEDBACK_WORDS} words required.`
                  : "Feedback looks good."}
              </span>
              <span className="text-gray-500 dark:text-gray-400">
                {strengthsCharCount} characters
              </span>
            </div>
          </div>

          <div className="p-4 bg-white border rounded-lg shadow-sm dark:bg-gray-800 dark:border-gray-700">
            <label className="flex items-center justify-between mb-2 font-medium">
              <span>Weaknesses</span>
              <span
                className={`text-sm font-medium ${getCounterColor(
                  weaknessesWordCount,
                  weaknesses
                )}`}
              >
                {weaknessesWordCount} / {MIN_FEEDBACK_WORDS}+ words
              </span>
            </label>

            <textarea
              ref={weaknessesRef}
              className={`w-full p-3 border rounded-lg dark:bg-gray-900 focus:outline-none focus:ring-2 transition ${getTextareaBorder(
                weaknessesWordCount,
                weaknesses
              )}`}
              rows="5"
              value={weaknesses}
              onChange={(e) => !isPreview && setWeaknesses(e.target.value)}
              disabled={isPreview}
              placeholder="Write at least 10 words about the instructor's weaknesses or areas for improvement..."
            />

            <div className="flex items-center justify-between mt-2 text-xs">
              <span
                className={`${getCounterColor(
                  weaknessesWordCount,
                  weaknesses
                )}`}
              >
                {!weaknesses.trim()
                  ? "Please provide your feedback."
                  : weaknessesWordCount < MIN_FEEDBACK_WORDS
                  ? `Minimum ${MIN_FEEDBACK_WORDS} words required.`
                  : "Feedback looks good."}
              </span>
              <span className="text-gray-500 dark:text-gray-400">
                {weaknessesCharCount} characters
              </span>
            </div>
          </div>
        </div>

        <div className="flex items-center hidden mt-4">
          <input
            id="anonymous"
            type="checkbox"
            checked={anonymous}
            onChange={(e) => !isPreview && setAnonymous(e.target.checked)}
            className="mr-2"
            disabled={isPreview}
          />
          <label htmlFor="anonymous" className="text-sm">
            Submit anonymously
          </label>
        </div>

        {!isPreview && (
          <>
            <div className="flex justify-end mt-4">
              <Button
                onClick={handleSubmit}
                disabled={
                  submitting ||
                  answeredCount < totalQuestions ||
                  !isStrengthsValid ||
                  !isWeaknessesValid
                }
              >
                {submitting ? "Submitting..." : "Submit Evaluation"}
              </Button>
            </div>

            <AlertDialog open={showConfirm} onOpenChange={setShowConfirm}>
              <AlertDialogContent>
                <AlertDialogHeader>
                  <AlertDialogTitle>Submit Evaluation?</AlertDialogTitle>
                  <AlertDialogDescription>
                    Are you sure you want to submit this evaluation? You won’t
                    be able to change your answers afterwards.
                  </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                  <AlertDialogCancel disabled={submitting}>
                    Cancel
                  </AlertDialogCancel>
                  <AlertDialogAction
                    onClick={handleSubmitConfirmed}
                    disabled={submitting}
                  >
                    Submit
                  </AlertDialogAction>
                </AlertDialogFooter>
              </AlertDialogContent>
            </AlertDialog>
          </>
        )}
      </div>
    </>
  );
}

/** The form's shape while the saved draft loads: as many questions, without their text. */
function QuestionsSkeleton({ criteria }) {
  return (
    <div role="status" className="space-y-6">
      <span className="sr-only">Loading your saved answers…</span>
      <Skeleton className="w-full h-10" />

      {criteria.map((c) => (
        <Card key={c.id} className="border dark:border-gray-700">
          <CardHeader className="px-4 py-2 space-y-2 bg-gray-100 rounded-t dark:bg-gray-800">
            <Skeleton className="w-48 h-7" />
            <Skeleton className="hidden w-full h-7 lg:block" />
          </CardHeader>
          <CardContent className="px-3 pt-4 lg:px-6">
            {c.questions.map((q) => (
              <div key={q.id} className={QUESTION}>
                <Skeleton className="w-3/4 h-6 ml-2" />
                <div className={RATINGS}>
                  {[5, 4, 3, 2, 1].map((opt) => (
                    <Skeleton
                      key={opt}
                      className="h-20 mx-1 lg:w-4 lg:h-4 lg:mx-auto lg:rounded-full"
                    />
                  ))}
                </div>
              </div>
            ))}
          </CardContent>
        </Card>
      ))}

      <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
        <Skeleton className="h-60" />
        <Skeleton className="h-60" />
      </div>
    </div>
  );
}

StudentQuestionnaire.layout = (page) => (
  <AuthenticatedLayout stickyContent>{page}</AuthenticatedLayout>
);

export default StudentQuestionnaire;
