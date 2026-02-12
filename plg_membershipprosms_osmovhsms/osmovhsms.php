<?php

defined('_JEXEC') or die;

//use Joomla\CMS\Http\HttpFactory;

//use Joomla\CMS\Factory;
//use Joomla\CMS\HTML\HTMLHelper;
//use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Log\Log;
use Joomla\Event\SubscriberInterface;
use Joomla\Event\Event;
use Joomla\CMS\Factory;

use Ovh\Api;

class plgMembershipProSMSOsmovhsms extends CMSPlugin implements SubscriberInterface

{

    public static function getSubscribedEvents(): array
    {
        return [
            'onMembershipProSendingSMSReminder' => 'onMembershipProSendingSMSReminder',
        ];
    }

	public function initLog() {
		Log::addLogger(
		       array(
				'text_file' => 'plgMembershipProSms_OvhSms.log.'.date('Ymd').'.php',
				'text_entry_format' => '{DATE} {TIME} {CLIENTIP} {UID} {PRIORITY} {CATEGORY} {MESSAGE}' 
			),
            		Log::ALL & Log::DEBUG & ~Log::WARNING  //& ~Log::DEBUG //& ~Log::WARNING 
		   );
	}

    public function onMembershipProSendingSMSReminder(Event $event)
    {
        $this->initLog();
        Log::add('PLUGIN REÇU Event='.json_encode($event->getName() ), Log::DEBUG, __FUNCTION__);

        $rows = $event->getArgument('rows');
        Log::add('rows='.json_encode($rows), Log::DEBUG, __FUNCTION__);

        if (empty($rows) || !is_array($rows)) {
            Log::add('Aucune donnée reçue.', Log::WARNING, __FUNCTION__);
            return;
        }

        foreach ($rows as $row) {
            if (!empty($row->phone)) {
                $this->sendSMS([$this->sanitize($row->phone)], $row->sms_message);
            }
	    else {
              Log::add('Pas de téléphone pour ' . $row->first_name . ' ' . $row->last_name, Log::WARNING, __FUNCTION__);
              Factory::getApplication()->enqueueMessage( 'Pas de téléphone pour ' . $row->first_name . ' ' . $row->last_name, 'WARNING');
            }
        }

        return true;
    }
	

	/**
	 * Method to send SMS messages
	 *
	 * @param   array   $phones
	 * @param   string  $smsMessage
	 * @param   string  $sender
	 */
	private function sendSMS($phones, $smsMessage)
	{
		self::initLog();
		Log::add('', Log::DEBUG, __FUNCTION__);

		$endpoint = 'ovh-eu';
		$applicationKey = $this->params->get('api_key');
		$applicationSecret = $this->params->get('api_secret');
		$consumer_key = $this->params->get('consumer_key');
		$sender = $this->params->get('sender');
		$serviceName = $this->params->get('serviceName','');

		$ovh = new Api(    $applicationKey,
				    $applicationSecret,
				    $endpoint,
				    $consumer_key);

		if ($ovh) {
			Log::add('Connexion OVH ok', Log::DEBUG, __FUNCTION__);

			$smsServices = $ovh->get('/sms/');
			foreach ($smsServices as $smsService) { 
				Log::add('smsService available : ' . $smsService, Log::INFO, __FUNCTION__);
			}

			//$virtualNumbers = null;
			//$virtualNumbers = $ovh->get("/sms/virtualNumbers");

			if ($smsServices)
			{
				if ( !$serviceName ) {	
					$serviceName = $smsServices[0];
					Log::add('param serviceName not defined, we use the first available '.$serviceName  , Log::INFO, __FUNCTION__);
				} else {
					Log::add('param serviceName defined, we use '.$serviceName  , Log::INFO, __FUNCTION__);
				}

				//$pendingSms = $ovh->get("/sms/" . $serviceName . "/jobs");
				//$smslist = null;//$ovh->get("/sms/" . $serviceName . "/outgoing");

				//verification of the sender
				//$sender_verif = $ovh->get("/sms/" . $serviceName . "/senders/"  . $sender);//TODO
				//Log::add('from '.json_encode($sender_verif) , Log::INFO, __FUNCTION__);

				$ret = $this->sendSmsOvh($ovh, $serviceName, $sender, $smsMessage, $phones);
				if (!$ret){
					Log::add('Error sending SMS'.json_encode($smsMessage) , Log::ERROR, __FUNCTION__);
					Log::add('Error sending SMS'.json_encode($phones) , Log::ERROR, __FUNCTION__);
				}
				else {
					Log::add('sending SMS by '.$serviceName , Log::INFO, __FUNCTION__);
					Log::add('from '.$sender , Log::INFO, __FUNCTION__);
					Log::add('* '.$smsMessage , Log::INFO, __FUNCTION__);
					Log::add('* '.json_encode($phones) , Log::INFO, __FUNCTION__);
				}
			}

		} else {
			Log::add('Connexion API OVH', Log::ERROR, __FUNCTION__);
		}

	}//sendSMS().

    private function sendSmsOvh (Api $ovh, string $serviceName, string $sender, string $messageText, $receivers)
    {
	self::initLog();
	Log::add('', Log::DEBUG, __FUNCTION__);

	$content = (object) array(
	    "charset"=> "UTF-8",		// Encodage du message. "UTF-8" pour caractères spéciaux, "GSM-7" pour ASCII simple.
	    "class"=> "phoneDisplay",		// "phoneDisplay" = SMS normal, "flash" = message s’affiche directement sur l’écran du destinataire.
	    "coding"=> "7bit",			// Type de codage pour le message. "7bit" = ASCII standard, "8bit" = données binaires, "ucs2" = Unicode (accents, emojis).
	    "message"=> $messageText,
	    "noStopClause"=> true,		// false = ajout automatique de la clause STOP pour désabonnement (obligatoire dans certains pays).
	    "priority"=> "high",		// Priorité du SMS. "high" = envoi plus rapide.
	    "receivers"=> $receivers,
	    "senderForResponse"=> false,	// true = le destinataire peut répondre au sender.
	    "sender" => $sender, 
	    "validityPeriod"=> 2880		// Durée de validité du SMS sur le réseau si non délivré immédiatement
	);

	Log::add( 'content=' . json_encode($content), Log::DEBUG, __FUNCTION__);
	$resultPostJob = $ovh->post('/sms/'. $serviceName . '/jobs', $content);
	Log::add( 'result=' . json_encode($resultPostJob), Log::DEBUG, __FUNCTION__);

	$app = Factory::getApplication();
	if (!empty($resultPostJob->invalidReceivers)) {
	    Log::add( 'Certains destinataires sont invalides : ' . implode(', ', $resultPostJob->invalidReceivers), Log::ERROR, __FUNCTION__);
	    $app->enqueueMessage(
		'Certains destinataires sont invalides : ' . implode(', ', $resultPostJob->invalidReceivers),
		'WARNING'
	    );
	}
	// Afficher le nombre de crédits dépensés
	if (isset($resultPostJob->totalCreditsRemoved) && $resultPostJob->totalCreditsRemoved > 0) {
	    Log::add( 'Nombre de crédits dépensés : ' . $resultPostJob->totalCreditsRemoved, Log::DEBUG, __FUNCTION__);
	    $app->enqueueMessage(
		'Nombre de crédits dépensés : ' . $resultPostJob->totalCreditsRemoved,
		'INFO'
	    );
	}

	$smsJobs = $ovh->get('/sms/'. $serviceName . '/jobs');
	Log::add( json_encode($smsJobs), Log::DEBUG, __FUNCTION__);

	return true;
	//TODO return if ok

    } // sendSmsOvh().

	/**
	 * Helper method used to sanitize phone numbers.
	 *
	 * @param   string  $phone  The phone number to sanitize.
	 *
	 * @return    string    The cleansed number.
	 */
	protected function sanitize($phone)
	{
		$phone = trim(str_replace(' ', '', $phone));

		if (substr($phone, 0, 1) != '+')
		{
			if (substr($phone, 0, 2) == '00')
			{
				$phone = '+' . substr($phone, 2);
			}
			else
			{
				$phone = $this->params->get('prefix') . $phone;
			}
		}

		return $phone;
	}

}//end_class.


