<?php

namespace App\Http\Controllers\Api;

use App\Services\QuestMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;



class ContactsController extends ApiController
{
    
    
    public function send(Request $request, QuestMail $mail)
    {
        $name = $request->get('name');
        $email = $request->get('email');
        $message = $request->get('message');

        if ($name && $email && $message)
        {
           
            $send_message = 'Имя: ' . $name . '<br>';
            $send_message .= 'Email: ' . $email . '<br>';
            $send_message .= 'Сообщение: ' . $message . '<br>';

            try {
                $mail->send((string) config('mail.contacts_to'), 'Гагара тур приложение. Сообщение', $send_message, 'text/html');
                $this->response->setData(['message' => 'Сообщение отправлено']);
                $this->response->toggleSuccess();
            } catch (\Throwable $e) {
                Log::warning('Contact email delivery failed', ['exception' => get_class($e), 'code' => $e->getCode()]);
                $this->response->setStatus(500);
                $this->response->setError('Не удалось отправить сообщение. Попробуй позже.');
            }
        }
        else 
        {
            $this->response->setError('Не все поля заполнены');
        } 
            
       
        return $this->response->responseData();

        
    }



}
