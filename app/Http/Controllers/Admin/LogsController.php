<?php namespace App\Http\Controllers\Admin;

use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Validator;
use Tobuli\Entities\File\TrackerLog;
use Tobuli\Exceptions\ValidationException;
use Tobuli\Helpers\Tracker;
use Tobuli\Helpers\TrackerConfig;

class LogsController extends BaseController {
    private $section = 'logs';

    private $trackerConfig;

    public function __construct(TrackerConfig $trackerConfig)
    {
        parent::__construct();

        $this->trackerConfig = $trackerConfig;

        $this->levels = [
            //'ALL' => 'ALL',
            //'FINEST' => 'FINEST',
            //'FINER' => 'FINER',
            //'FINE' => 'FINE',
            //'CONFIG' => 'CONFIG',
            'info'    => 'INFO',
            'warning' => 'WARNING',
            'severe'  => 'SEVERE',
            'off'     => 'OFF',
        ];
    }

    public function index()
    {
        $items = TrackerLog::all()
            ->filter(function ($item) {
                return strpos($item->basename, 'wrapper.log') === false;
            })
            ->sortByDesc(function($item) {
                return $item->created_at;
            })
            ->paginate(20);

        return view('admin::Logs.' . (Request::ajax() ? 'table' : 'index'), [
            'items'   => $items,
            'section' => $this->section,
        ]);
    }

    /**
     * Download tracker log file.
     *
     * @return mixed
     */
    public function download($id)
    {
        try {
            $file = TrackerLog::find($id);
        } catch (\Exception $e) {
            return redirect(route('admin.logs.index'));
        }

        return Response::download($file->path);
    }

    /**
     * Delete tracker log files: the selected ones, or every tracker log when "all" is sent.
     *
     * @return mixed
     */
    public function delete()
    {
        if (Request::input('all')) {
            $files = TrackerLog::all()->filter(function ($file) {
                return strpos($file->basename, 'tracker-server.log') === 0;
            });
        } else {
            $files = collect((array) Request::input('id'))->filter()->map(function ($id) {
                return TrackerLog::find($id); // null when the file is already gone
            })->filter();
        }

        $deleted = $failed = $inUse = 0;

        foreach ($files as $file) {
            // MotoTrack: deleting the log Traccar is writing to frees no disk space until Traccar restarts
            if ($file->basename === 'tracker-server.log' && strtotime($file->created_at) > time() - 3600) {
                $inUse++;
                continue;
            }

            $wrapper = 'wrapper.log.' . date('Ymd', strtotime($file->created_at)) . '.gz';
            $wrapperPath = dirname($file->path) . '/' . $wrapper;

            if (! $file->delete()) {
                $failed++;
                continue;
            }

            $deleted++;

            if (is_file($wrapperPath)) {
                (new TrackerLog($wrapperPath))->delete();
            }
        }

        $message = "Deleted: {$deleted}.";

        if ($inUse) {
            $message .= ' tracker-server.log was kept because the tracker is still writing to it.';
        }

        if ($failed) {
            $message .= " Not deleted: {$failed}. The web server may not have permission; they were queued for the queue worker. Reload in a minute to check.";
        }

        return Response::json(['status' => 1, 'message' => $message]);
    }

    public function configForm()
    {
        $level = $this->trackerConfig->get('logger.level');

        return view('admin::Logs.config', [
            'current' => strtolower($level),
            'levels'  => $this->levels,
            'section' => $this->section,
        ]);
    }

    public function configSet()
    {
        $validator = Validator::make(request()->all(), [
            'level' => 'required|in:' . implode(',', array_keys($this->levels)),
        ]);

        if ($validator->fails())
            throw new ValidationException($validator->errors());

        $this->trackerConfig->set('logger.level', request()->get('level'));
        $this->trackerConfig->generate();

        (new Tracker())->actor($this->user)->restart();

        return Response::json(['status' => 1]);
    }
}
