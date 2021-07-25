import httpStatus from 'http-status';
import { AppService } from '../services';

export class ServiceController {

	public async create ( req, res ) {
		const data = req.body;

		try {
			const app = await new AppService().createApp( data );
			res.status( httpStatus.CREATED ).send( app );
		} catch ( err ) {
			res.status( httpStatus.BAD_REQUEST ).send( {
				message: "Error while creating a new service."
			} );
		}
	}

	// Get a service by id
	public async get ( req, res ) {
		const id = req.params.id;

		try {
			const app = await new AppService().getApp( id );
			res.status( httpStatus.OK ).send( app );
		} catch ( err ) {
			res.status( httpStatus.NOT_FOUND ).send( {
				message: "Service not found."
			} );
		}
	}

	// Get all services
	public async getAll( req, res ) {
		try {
			const apps = await new AppService().getApps();
			res.status( httpStatus.OK ).send( apps );
		} catch ( err ) {
			res.status( httpStatus.NOT_FOUND ).send( {
				message: "Error while getting all services."
			} );
		}
	}
}
