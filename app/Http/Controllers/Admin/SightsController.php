<?php

namespace App\Http\Controllers\Admin;

use App\Models\Quest;
use App\Models\Task;
use App\Models\Sight;
use App\Services\ImageService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class SightsController extends Controller
{
    public function index()
    {
        $perpage = 20;
        $sights = Sight::whereHas('quest')->with('quest:id,title')->orderByDesc('quest_id')->orderBy('step')->paginate($perpage);

        return view('admin.sights.index', compact(
            'sights',
        ));
    }
    public function quest($quest_id)
    {
        $perpage = 20;
        $quest = Quest::select('id', 'title')->findOrFail($quest_id);
        $sights = Sight::with(['quest:id,title'])->where('quest_id', $quest_id)->orderBy('step', 'ASC')->paginate($perpage);

        return view('admin.sights.index', compact(
            'sights',
            'quest',
        ));
    }
    public function create($quest_id = 0)
    {
        $quests = Quest::pluck('id', 'title')->all();
        $step = Sight::checkStep(1, $quest_id);
        return view('admin.sights.create', compact(
            'quests',
            'quest_id',
            'step',
        ));
    }


    public function store(Request $request)
    {
        $validatedData = $request->validate([
            'title' => 'required',
            'step' => 'required',
            'quest_id' => [
                'required',
                function ($attribute, $value, $fail) {
                    $quest = Quest::find($value);
                    if (!$quest) {
                        $fail('Выбранный квест не существует.');
                    }
                },
            ],
            'image' => 'nullable|string',
            'description' => 'required',
            'address' => 'required',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'ar_instruction' => 'nullable|string',

            'task1_text' => ['nullable', 'array'],
            'task1_text.*' => ['nullable', 'string'],
            'task1_image' => ['nullable', 'array'],
            'task1_image.*' => ['nullable', 'string'],
            'task1_text' => [
                function ($attribute, $value, $fail) {
                    $texts = request()->input('task1_text', []);
                    $images = request()->input('task1_image', []);
                    $hasText = array_filter($texts, fn($text) => !empty(trim($text)));
                    $hasImg = array_filter($images, fn($img) => !empty(trim($img)));

                    if (empty($hasText) && empty($hasImg)) {
                        $fail('Вы должны заполнить хотя бы одно текстовое поле или указать ссылку на изображение в Вопросе 1.');
                    }
                }
            ],

            'answer1' => ['required', 'string', 'max:255'],

            'task2_text' => ['nullable', 'string'],
            'task2_image' => ['nullable', 'string'],

            'answer2' => ['required', 'string', 'max:255'],
            'answer2_explanation' => ['nullable', 'string'],

        ]);

        $sight = Sight::create([
            'title' => $validatedData['title'],
            'quest_id' => $validatedData['quest_id'],
            'answer1' => mb_strtolower(trim($validatedData['answer1'])),
            'answer2' => mb_strtolower(trim($validatedData['answer2'])),
            'answer2_explanation' => $validatedData['answer2_explanation'] ?? null,
            'step' => Sight::checkStep($validatedData['step'], $validatedData['quest_id']),
            'description' => $validatedData['description'],
            'address' => $validatedData['address'],
            'latitude' => $validatedData['latitude'],
            'longitude' => $validatedData['longitude'],
            'ar_instruction' => $validatedData['ar_instruction'] ?? null,
            'image' => $validatedData['image'] ?? null,
        ]);

        // Task 1

        for ($i = 0; $i <= 2; $i++) {
            $taskText = $validatedData['task1_text'][$i] ?? null;
            $taskImage = $validatedData['task1_image'][$i] ?? null;

            if (!empty($taskText) || !empty($taskImage)) {
                Task::create([
                    'quest_id' => $validatedData['quest_id'],
                    'sight_id' => $sight->id,
                    'text' => $taskText,
                    'image' => $taskImage,
                    'type' => 1,
                ]);
            }
        }

        $this->saveTask2($validatedData, $sight);

        return redirect()->route('admin.sights.edit', $sight->id)->with('success', 'Достопримечательность успешно добавлена!');
    }


    public function edit($id)
    {
        $sight = Sight::whereHas('quest')->findOrFail($id);

        $quests = Quest::pluck('id', 'title')->all();
        $tasks = Task::where('sight_id', $id)->whereIn('type', [1, 2])->get();
        $questions = [1 => [], 2 => []];

        foreach ($tasks as $task) {
            $questions[$task->type][] = [
                'id' => $task->id,
                'text' => $task->text,
                'image' => $task->image
            ];
        }

        $fillValue = ['id' => null, 'text' => null, 'image' => null];

        $question1 = array_pad($questions[1], 3, $fillValue);
        $question2 = $questions[2];


        return view('admin.sights.edit', compact(
            'sight',
            'quests',
            'question1',
            'question2',
        ));
    }


    public function update(Request $request, $id)
    {
        $sight = Sight::whereHas('quest')->findOrFail($id);

        $validatedData = $this->validateUpdateRequest($request, $sight);

        $sight->update([
            'title' => $validatedData['title'],
            'quest_id' => $validatedData['quest_id'],
            'answer1' => mb_strtolower(trim($validatedData['answer1'])),
            'answer2' => mb_strtolower(trim($validatedData['answer2'])),
            'answer2_explanation' => $validatedData['answer2_explanation'] ?? null,
            'step' => $validatedData['step'],
            'description' => $validatedData['description'],
            'address' => $validatedData['address'],
            'latitude' => $validatedData['latitude'],
            'longitude' => $validatedData['longitude'],
            'ar_instruction' => $validatedData['ar_instruction'] ?? null,
            'image' => $validatedData['image'],
        ]);

        $this->updateTask1($validatedData, $sight);
        $this->saveTask2($validatedData, $sight);

        return redirect()->route('admin.sights.edit', $sight->id)->with('success', 'Достопримечательность успешно отредактирована!');
    }

    private function validateUpdateRequest(Request $request, Sight $sight)
    {
        $stepRules = ['required', 'integer', 'min:1'];
        if ($request->input('quest_id') != $sight->quest_id || $request->input('step') != $sight->step) {
            $stepRules[] = Rule::unique('sights', 'step')->where('quest_id', $request->input('quest_id'))->ignore($sight);
        }

        return $request->validate([
            'title' => 'required',
            'step' => $stepRules,
            'quest_id' => ['required', 'integer', Rule::exists('quests', 'id')->whereNull('deleted_at')],
            'image' => 'nullable|string',
            'description' => 'required',
            'address' => 'required',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'ar_instruction' => 'nullable|string',

            'task1_id' => ['nullable', 'array'],
            'task1_text' => ['nullable', 'array'],
            'task1_text.*' => ['nullable', 'string'],
            'task1_image' => ['nullable', 'array'],
            'task1_image.*' => ['nullable', 'string'],
            'task1_text' => [
                function ($attribute, $value, $fail) {
                    $texts = request()->input('task1_text', []);
                    $images = request()->input('task1_image', []);
                    $hasText = array_filter($texts, fn($text) => !empty(trim($text)));
                    $hasImg = array_filter($images, fn($img) => !empty(trim($img)));

                    if (empty($hasText) && empty($hasImg)) {
                        $fail('Вы должны заполнить хотя бы одно текстовое поле или указать ссылку на изображение.');
                    }
                }
            ],

            'answer1' => ['required', 'string', 'max:255'],

            'task2_text' => ['nullable', 'string'],
            'task2_image' => ['nullable', 'string'],

            'answer2' => ['required', 'string', 'max:255'],
            'answer2_explanation' => ['nullable', 'string'],

        ]);
    }

    private function updateTask1($validatedData, $sight)
    {
        for ($i = 0; $i <= 2; $i++) {
            $taskText = $validatedData['task1_text'][$i] ?? null;
            $taskImage = $validatedData['task1_image'][$i] ?? null;
            $taskId = $validatedData['task1_id'][$i] ?? null;

            if (!empty($taskId)) {
                $task1 = $sight->tasks()->where('type', 1)->find($taskId);
                if ($task1) {
                    // Если новая ссылка на изображение и текст пустые — удаляем позицию
                    if (empty($taskText) && empty($taskImage)) {
                        $task1->delete();
                    } else {
                        // Иначе просто обновляем
                        $task1->update([
                            'text' => $taskText,
                            'image' => $taskImage,
                        ]);
                    }
                }
            } elseif (!empty($taskText) || !empty($taskImage)) {
                // Если ID нет, но данные есть — создаем новую запись
                Task::create([
                    'quest_id' => $validatedData['quest_id'],
                    'sight_id' => $sight->id,
                    'text' => $taskText,
                    'image' => $taskImage,
                    'type' => 1,
                ]);
            }
        }
    }
    
    private function saveTask2(array $validatedData, Sight $sight): void
    {
        $text = $validatedData['task2_text'] ?? null;
        $image = $validatedData['task2_image'] ?? null;
        if (blank($text) && blank($image)) {
            Task::where('sight_id', $sight->id)->where('type', 2)->delete();
            return;
        }

        Task::updateOrCreate(['sight_id' => $sight->id, 'type' => 2], [
            'quest_id' => $validatedData['quest_id'],
            'text' => $text,
            'image' => $image,
        ]);
    }

    public function destroy($id)
    {
        $sight = Sight::whereHas('quest')->findOrFail($id);
        $sight->delete();

        return redirect()->route('admin.sights.quest', $sight->quest_id)->with('success', 'Достопримечательность перемещена в корзину.');
    }

    public function trash()
    {
        $items = Sight::onlyTrashed()->with(['quest' => fn ($query) => $query->withTrashed()])
            ->latest('deleted_at')->orderByDesc('id')->paginate(20);

        return view('admin.trash', ['items' => $items, 'section' => 'sights', 'title' => 'Корзина достопримечательностей']);
    }

    public function restore($id)
    {
        $sight = Sight::onlyTrashed()->findOrFail($id);
        if (!$sight->quest()->exists()) {
            return redirect()->route('admin.sights.trash')->with('error', 'Сначала восстановите квест этой достопримечательности.');
        }
        if (Sight::where('quest_id', $sight->quest_id)->where('step', $sight->step)->exists()) {
            return redirect()->route('admin.sights.trash')->with('error', 'Этот шаг уже занят. Освободите его перед восстановлением.');
        }

        $sight->restore();

        return redirect()->route('admin.sights.trash')->with('success', 'Достопримечательность восстановлена.');
    }

    // For now i remove these methods - not comfortable to upload image, better to just set the image path
    /*
    private function getImageFolderPath($questSlug)
    {
        $slug = explode('-', $questSlug);
        $tripNumber = filter_var($slug[1], FILTER_SANITIZE_NUMBER_INT);
        $imageFolderPath = "/{$slug[0]}/{$slug[1]}/";

        return [$imageFolderPath, $tripNumber];
    }

    private function updateSightImage(Request $request, $sight, $validatedData, $imageFolderPath)
    {
        $imagePath = $sight->image;

        if ($request->hasFile('image')) {
            $image = $request->file('image');
            $extension = $image->getClientOriginalExtension();
            $fileName = "{$validatedData['step']}.{$extension}";
            $imagePath = "{$imageFolderPath}{$fileName}";

            $image->storeAs("public/img{$imageFolderPath}", $fileName, 'public_uploads');
        }

        return $imagePath;
    }

    private function getSightUpdateData($validatedData, $imagePath)
    {
        return [
            'title' => $validatedData['title'],
            'quest_id' => $validatedData['quest_id'],
            'answer1' => mb_strtolower(trim($validatedData['answer1'])),
            'answer2' => mb_strtolower(trim($validatedData['answer2'])),
            'step' => $validatedData['step'],
            'description' => $validatedData['description'],
            'address' => $validatedData['address'],
            'latitude' => $validatedData['latitude'],
            'longitude' => $validatedData['longitude'],
            'image' => $imagePath,
        ];
    }

    private function handleTaskImage($task, &$taskImage, $uploadedImage, $imageFolderPath, $step, $suffix)
    {
        if ($task->image && !$taskImage) {
            $imageService = new ImageService();
            $imageService->deleteImage($task->image);
        }

        if ($uploadedImage) {
            $taskImage = Task::createTaskImage($uploadedImage, $imageFolderPath, $step, $suffix);
        }
    }
    */
}
