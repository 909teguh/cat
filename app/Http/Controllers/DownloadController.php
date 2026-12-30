<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\User;
use App\Services\Exam\ExamResultService;
use App\Services\Exam\ResultExportService;
use App\Services\Import\ParticipantImportService;
use App\Services\Import\QuestionImportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DownloadController extends Controller
{
    public function participantTemplate(Request $request, ParticipantImportService $service): BinaryFileResponse
    {
        $this->ensureAdmin($request);

        return $this->downloadGenerated('template-peserta.xlsx', fn (string $path) => $service->writeTemplate($path));
    }

    public function questionTemplate(Request $request, QuestionImportService $service): BinaryFileResponse
    {
        $this->ensureAdmin($request);

        return $this->downloadGenerated('template-soal.xlsx', fn (string $path) => $service->writeTemplate($path));
    }

    public function results(Request $request, ExamResultService $resultService, ResultExportService $exporter): BinaryFileResponse
    {
        $this->ensureAdmin($request);

        $exam = Exam::query()->findOrFail($request->integer('exam'));
        $sessionId = $request->integer('session');
        $sessionId = $sessionId > 0 ? $sessionId : null;
        $result = $resultService->forExam($exam, $sessionId);

        return $this->downloadGenerated(
            'hasil-ujian-'.$exam->getKey().($sessionId !== null ? '-sesi-'.$sessionId : '').'.xlsx',
            fn (string $path) => $exporter->write($path, $result, $sessionId === null),
        );
    }

    public function beritaAcara(Request $request, ExamResultService $resultService): Response
    {
        $this->ensureAdmin($request);

        $session = ExamSession::query()->with(['exam.examType'])->findOrFail($request->integer('session'));
        $result = $resultService->forSession($session);

        $pdf = Pdf::loadView('pdf.berita-acara', [
            'session' => $session,
            'result' => $result,
            'generatedAt' => now(),
        ])->setPaper('a4', 'portrait');

        return $pdf->download('berita-acara-sesi-'.$session->getKey().'.pdf');
    }

    public function sessionCards(Request $request): Response
    {
        $this->ensureStaff($request);

        $session = ExamSession::query()->with(['exam', 'enrollments.participant'])->findOrFail($request->integer('session'));

        $enrollments = $session->enrollments
            ->sortBy(fn ($enrollment): string => $enrollment->participant->name)
            ->values();

        $pdf = Pdf::loadView('pdf.participant-cards', [
            'session' => $session,
            'enrollments' => $enrollments,
        ])->setPaper('a4', 'portrait');

        return $pdf->download('kartu-peserta-sesi-'.$session->getKey().'.pdf');
    }

    private function ensureAdmin(Request $request): void
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->isAdmin(), 403);
    }

    private function ensureStaff(Request $request): void
    {
        $user = $request->user();

        abort_unless($user instanceof User && ($user->isAdmin() || $user->isSupervisor()), 403);
    }

    /**
     * @param  callable(string): void  $writer
     */
    private function downloadGenerated(string $filename, callable $writer): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'cat-xlsx-');

        if ($path === false) {
            abort(500, 'Tidak dapat membuat file sementara.');
        }

        $writer($path);

        return response()
            ->download($path, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }
}
