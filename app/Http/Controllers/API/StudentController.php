<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\Course;
use App\Http\Resources\StudentResource;
use Illuminate\Http\Request;

class StudentController extends Controller
{
    // Display all students
    public function index(Request $request)
    {
        // Validate search parameter
        $validated = $request->validate([
            'search' => 'nullable|string|max:100',
        ]);

        // Start student query
        $query = Student::with('courseDetails');

        // Apply search when a search term is provided
        if (!empty($validated['search'])) {

            $search = trim($validated['search']);

            $query->where(function ($q) use ($search) {

                // Search student name
                $q->where('name', 'LIKE', "%{$search}%")

                    // Search email
                    ->orWhere('email', 'LIKE', "%{$search}%")

                    // Search phone
                    ->orWhere('phone', 'LIKE', "%{$search}%")

                    // Search related course name
                    ->orWhereHas('courseDetails', function ($courseQuery) use ($search) {

                        $courseQuery->where(
                            'name',
                            'LIKE',
                            "%{$search}%"
                        );

                    });

            });

        }

        // Apply sorting and pagination
        $students = $query
            ->latest()
            ->paginate(4)
            ->withQueryString();

        return StudentResource::collection($students);
    }

    // Create a student
    public function store(Request $request)
    {
        // Validate incoming request
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:students,email',
            'phone' => 'required|string|max:255',
            'course_id' => 'required|exists:courses,id',
            'marks' => 'required|integer',
            'date_of_birth' => 'nullable|date',
            'profile_image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        // Retrieve selected course
        $course = Course::findOrFail($validated['course_id']);

        // Store uploaded profile image
        if ($request->hasFile('profile_image')) {

            $validated['profile_image'] = $request
                ->file('profile_image')
                ->store('students', 'public');
        }

        // Preserve existing course field behaviour
        $validated['course'] = $course->name;

        // Create student record
        $student = Student::create($validated);

        // Return created student
        return (new StudentResource(
            $student->load('courseDetails')
        ))
            ->response()
            ->setStatusCode(201);
    }


    // Display one student
    public function show(string $id)
    {
        $student = Student::with('courseDetails')->findOrFail($id);

        return new StudentResource($student);
    }

    // Update a student
    public function update(Request $request, string $id)
    {
        // Find the existing student
        $student = Student::findOrFail($id);

        // Validate the submitted information
        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',

            'email' => 'sometimes|required|email|unique:students,email,' . $student->id,

            'phone' => 'sometimes|required|string|max:255',

            'course_id' => 'sometimes|required|exists:courses,id',

            'marks' => 'sometimes|required|integer',

            'date_of_birth' => 'sometimes|nullable|date',

            'profile_image' => 'sometimes|nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        // Update course name when course_id is submitted
        if (isset($validated['course_id'])) {
            $course = Course::findOrFail($validated['course_id']);

            $validated['course'] = $course->name;
        }

        // Keep the previous image path
        $oldImage = $student->profile_image;

        // Upload a replacement image if provided
        if ($request->hasFile('profile_image')) {

            $newImage = $request->file('profile_image')
                ->store('students', 'public');

            $validated['profile_image'] = $newImage;
        }

        // Update student record
        $student->update($validated);

        // Delete previous image only after successful replacement
        if (
            !empty($validated['profile_image']) &&
            $oldImage &&
            $oldImage !== $validated['profile_image']
        ) {
            Storage::disk('public')->delete($oldImage);
        }

        // Return updated student information
        return new StudentResource(
            $student->fresh('courseDetails')
        );
    }


    // Delete a student
    public function destroy(string $id)
    {
        $student = Student::findOrFail($id);

        $student->delete();

        return response()->json([
            'message' => 'Student deleted successfully'
        ], 200);
    }
}
